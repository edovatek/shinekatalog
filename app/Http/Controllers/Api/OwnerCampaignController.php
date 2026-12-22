<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SendOwnerCampaignEmail;
use App\Mail\OwnerCampaignMail;
use App\Models\AuditLog;
use App\Models\OwnerEmailCampaign;
use App\Models\OwnerEmailRecipient;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class OwnerCampaignController extends Controller
{
    private const CONTENT_RULES = ['subject' => ['required', 'string', 'max:180'], 'body' => ['required', 'string', 'max:10000']];

    public function recipients(Request $request)
    {
        return Store::query()
            ->select(['id', 'owner_id', 'name', 'slug', 'plan', 'status', 'created_at'])
            ->selectSub(OwnerEmailRecipient::query()->selectRaw('max(created_at)')->whereColumn('user_id', 'stores.owner_id'), 'last_campaign_at')
            ->with(['owner:id,name,email,email_verified_at,account_status,created_at', 'subscription:id,store_id,status,renews_at'])
            ->when($request->boolean('expiring'), fn ($q) => $q->whereHas('subscription', fn ($s) => $s->where('status', 'active')->whereBetween('renews_at', [now(), now()->addDays(30)])))
            ->latest()->get();
    }

    public function index(Request $request)
    {
        $page = OwnerEmailCampaign::query()->latest('id')->withCount([
            'recipients as sent_count' => fn ($q) => $q->where('status', 'sent'),
            'recipients as failed_count' => fn ($q) => $q->where('status', 'failed'),
            'recipients as queued_count' => fn ($q) => $q->where('status', 'queued'),
        ])->withMax('recipients as last_activity_at', 'updated_at')->paginate(10);

        return [
            'data' => $page->getCollection()->map(fn ($campaign) => [
                'id' => $campaign->id, 'subject' => $campaign->subject, 'body' => $campaign->body, 'created_at' => $campaign->created_at,
                'recipient_count' => $campaign->recipient_count, 'sent_count' => $campaign->sent_count,
                'failed_count' => $campaign->failed_count, 'queued_count' => $campaign->queued_count,
                // Nothing has moved for five minutes: the worker is off or the daily limit was reached.
                'stalled' => $campaign->queued_count > 0 && now()->subMinutes(5)->gt($campaign->last_activity_at),
            ]),
            'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
            'limits' => ['per_campaign' => $this->maxRecipients(), 'per_minute' => SendOwnerCampaignEmail::PER_MINUTE, 'per_day' => SendOwnerCampaignEmail::perDay()],
        ];
    }

    public function show(int $campaign)
    {
        return OwnerEmailCampaign::findOrFail($campaign)->recipients()
            ->with(['user:id,name', 'store:id,name'])
            ->orderByRaw("case status when 'failed' then 0 when 'queued' then 1 else 2 end")->orderBy('id')
            ->paginate(25, ['id', 'user_id', 'store_id', 'email', 'status', 'sent_at', 'error']);
    }

    public function store(Request $request)
    {
        $max = $this->maxRecipients();
        $data = $request->validate(['store_ids' => ['required', 'array', 'min:1'], 'store_ids.*' => ['integer']] + self::CONTENT_RULES);
        // One email per owner. For several stores, use the one whose plan ends first.
        $stores = Store::with(['owner', 'subscription'])->whereIn('id', array_unique($data['store_ids']))
            ->whereHas('owner', fn ($q) => $q->where('account_status', 'active')->whereNotNull('email_verified_at'))->get()
            ->sortBy([fn ($a, $b) => ($a->subscription?->renews_at?->timestamp ?? PHP_INT_MAX) <=> ($b->subscription?->renews_at?->timestamp ?? PHP_INT_MAX), fn ($a, $b) => $a->id <=> $b->id])
            ->unique('owner_id')->values();
        abort_if($stores->isEmpty(), 422, 'No selected store has an active, verified owner.');
        abort_if($stores->count() > $max, 422, "Choose up to {$max} store owners per campaign. You selected {$stores->count()}.");

        $campaign = DB::transaction(function () use ($request, $data, $stores) {
            $campaign = OwnerEmailCampaign::create(['created_by' => $request->user()->id, 'subject' => $data['subject'], 'body' => $data['body'], 'recipient_count' => $stores->count(), 'status' => 'queued']);
            foreach ($stores as $store) {
                $campaign->recipients()->create(['user_id' => $store->owner_id, 'store_id' => $store->id, 'email' => $store->owner->email, 'status' => 'queued']);
            }

            return $campaign;
        });
        $this->dispatchRecipients($campaign->recipients()->orderBy('id')->pluck('id'));
        $this->audit($request, 'owner_campaign.queued', $campaign, ['recipient_count' => $campaign->recipient_count, 'subject' => $campaign->subject]);

        return response()->json(['message' => "{$campaign->recipient_count} email(s) queued.", 'campaign_id' => $campaign->id, 'recipient_count' => $campaign->recipient_count], 202);
    }

    public function retry(Request $request, int $campaign)
    {
        $target = OwnerEmailCampaign::findOrFail($campaign);
        $ids = DB::transaction(function () use ($target) {
            $ids = $target->recipients()->where('status', 'failed')->lockForUpdate()->orderBy('id')->pluck('id');
            $target->recipients()->whereIn('id', $ids)->update(['status' => 'queued', 'error' => null]);

            return $ids;
        });
        abort_if($ids->isEmpty(), 422, 'This campaign has no failed emails to retry.');
        $target->update(['status' => 'queued']);
        $this->dispatchRecipients($ids);
        $this->audit($request, 'owner_campaign.retried', $target, ['recipient_count' => $ids->count()]);

        return response()->json(['message' => "{$ids->count()} failed email(s) queued again."], 202);
    }

    public function test(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:255'], 'store_id' => ['nullable', 'integer']] + self::CONTENT_RULES);
        $store = isset($data['store_id']) ? Store::with(['owner', 'subscription'])->find($data['store_id']) : null;
        $values = $store ? SendOwnerCampaignEmail::placeholders($store->owner->name, $store) : ['{owner_name}' => 'Sample Owner', '{store_name}' => 'Sample Store', '{plan_name}' => 'Starter', '{expiry_date}' => now()->addDays(30)->format('F j, Y')];
        try {
            Mail::to($data['email'])->send(new OwnerCampaignMail('[Test] '.strtr($data['subject'], $values), strtr($data['body'], $values)));
        } catch (\Throwable $error) {
            report($error);
            abort(502, 'The mail server did not accept the test email. Check the MAIL_ settings and try again.');
        }

        return ['message' => "Test email sent to {$data['email']}."];
    }

    private function dispatchRecipients($ids): void
    {
        foreach ($ids->values() as $index => $id) {
            SendOwnerCampaignEmail::dispatch($id)->delay(now()->addSeconds($index * SendOwnerCampaignEmail::SECONDS_APART));
        }
    }

    private function maxRecipients(): int
    {
        return max(1, (int) config('shinekatalog.campaign_max_recipients', 500));
    }

    private function audit(Request $request, string $action, OwnerEmailCampaign $campaign, array $values): void
    {
        AuditLog::create(['actor_id' => $request->user()->id, 'action' => $action, 'target_type' => $campaign::class, 'target_id' => $campaign->id, 'old_values' => [], 'new_values' => $values, 'ip_address' => $request->ip()]);
    }
}
