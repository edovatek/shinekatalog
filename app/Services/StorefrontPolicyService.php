<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StorefrontPolicyDefault;
use App\Models\StorePolicyProfile;
use App\Models\StorePolicyVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Storefront Terms / Privacy / Cookie notices.
 *
 * Documents are structured JSON blocks (never HTML):
 *   {type, line_spacing, runs:[{text, bold}]}
 * A store's published policy is an append-only list of versions. A store with
 * no published version falls back to the platform defaults (version 0).
 */
class StorefrontPolicyService
{
    public const KEYS = ['terms', 'privacy', 'cookies'];
    public const BLOCK_TYPES = ['paragraph', 'heading', 'subheading', 'bullet', 'numbered'];
    private const MAX_BLOCKS = 200;
    private const MAX_BYTES = 200000;
    private const FALLBACK_DATE = '2026-12-21T00:00:00+00:00';

    /** Validation rules for a {terms, privacy, cookies} document set. */
    public static function documentRules(string $field, bool $required = true): array
    {
        $markup = function (string $attribute, mixed $value, \Closure $fail): void {
            if (is_string($value) && preg_match('/<\s*\/?\s*[a-z!?]/i', $value)) {
                $fail('Markup is not allowed in policy text.');
            }
        };

        return [
            $field => [$required ? 'required' : 'sometimes', 'array', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! is_array($value) || array_diff(array_keys($value), self::KEYS)) {
                    $fail('Only terms, privacy and cookies documents are supported.');
                } elseif (strlen((string) json_encode($value)) > self::MAX_BYTES) {
                    $fail('The policy documents are too large.');
                }
            }],
            "$field.*" => ['array', 'max:'.self::MAX_BLOCKS],
            "$field.*.*" => ['array'],
            "$field.*.*.type" => ['required', Rule::in(self::BLOCK_TYPES)],
            "$field.*.*.line_spacing" => ['required', 'numeric', 'between:1,3'],
            "$field.*.*.runs" => ['required', 'array', 'min:1', 'max:200'],
            "$field.*.*.runs.*.text" => ['present', 'nullable', 'string', 'max:5000', $markup],
            "$field.*.*.runs.*.bold" => ['required', 'boolean'],
        ];
    }

    /** Reduce validated input to exactly the supported shape. */
    public function normalize(array $input): array
    {
        $out = [];
        foreach (self::KEYS as $key) {
            $out[$key] = [];
            foreach (array_values($input[$key] ?? []) as $block) {
                $out[$key][] = [
                    'type' => (string) $block['type'],
                    'line_spacing' => (float) $block['line_spacing'],
                    'runs' => array_map(fn ($run) => [
                        'text' => (string) ($run['text'] ?? ''),
                        'bold' => (bool) $run['bold'],
                    ], array_values($block['runs'])),
                ];
            }
        }

        return $out;
    }

    // ---------------------------------------------------------------- defaults

    public function currentDefaults(): array
    {
        $row = StorefrontPolicyDefault::orderByDesc('revision')->first();
        if ($row) {
            return [
                'revision' => (int) $row->revision,
                'core_documents' => $this->normalize($row->core_documents ?? []),
                'documents' => $this->normalize($row->documents ?? []),
                'updated_at' => $row->updated_at?->toIso8601String() ?? self::FALLBACK_DATE,
            ];
        }

        $built = $this->builtInDefaults();

        return ['revision' => 1] + $built + ['updated_at' => self::FALLBACK_DATE];
    }

    public function saveDefaults(array $core, array $documents, int $actorId, ?int $expectedRevision): array
    {
        return DB::transaction(function () use ($core, $documents, $actorId, $expectedRevision) {
            $current = $this->currentDefaults();
            if ($expectedRevision !== null && $expectedRevision !== $current['revision']) {
                abort(409, 'The default policies changed. Reload them and try again.');
            }
            StorefrontPolicyDefault::create([
                'revision' => $current['revision'] + 1,
                'core_documents' => $this->normalize($core),
                'documents' => $this->normalize($documents),
                'updated_by' => $actorId,
            ]);

            return $this->currentDefaults();
        });
    }

    // ----------------------------------------------------------------- profile

    public function profile(Store $store): StorePolicyProfile
    {
        return StorePolicyProfile::firstOrCreate(['store_id' => $store->id], ['owner_can_edit' => false, 'lock_version' => 1]);
    }

    public function publishedSnapshot(Store $store): array
    {
        $version = StorePolicyVersion::where('store_id', $store->id)->orderByDesc('version')->first();
        if ($version) {
            return $this->versionSnapshot($store, $version);
        }

        $defaults = $this->currentDefaults();

        return $this->snapshot($store, 0, $defaults['updated_at'], $defaults['revision'], $defaults['core_documents'], $defaults['documents'], $this->settingsEmail($store));
    }

    public function historySnapshot(Store $store, int $version): ?array
    {
        if ($version === 0) {
            $defaults = $this->currentDefaults();

            return $this->snapshot($store, 0, $defaults['updated_at'], $defaults['revision'], $defaults['core_documents'], $defaults['documents'], $this->settingsEmail($store));
        }
        $row = StorePolicyVersion::where('store_id', $store->id)->where('version', $version)->first();

        return $row ? $this->versionSnapshot($store, $row) : null;
    }

    public function profilePayload(Store $store): array
    {
        $profile = $this->profile($store);
        $published = $this->publishedSnapshot($store);
        $draft = null;
        if (! empty($profile->draft)) {
            $d = $profile->draft;
            $draft = $this->snapshot(
                $store,
                $published['version'] + 1,
                ($profile->draft_updated_at ?? $profile->updated_at)?->toIso8601String() ?? self::FALLBACK_DATE,
                (int) ($d['template_revision'] ?? $published['template_revision']),
                $d['core_documents'] ?? $published['core_documents'],
                $d['documents'] ?? $published['documents'],
                $d['privacy_contact_email'] ?? null,
            );
        }
        $settings = $store->settings;

        return [
            'store_id' => (int) $store->id,
            'store_name' => $store->name,
            'plan' => $store->plan,
            'owner_can_edit' => (bool) $profile->owner_can_edit,
            'lock_version' => (int) $profile->lock_version,
            'published' => $published,
            'draft' => $draft,
            'privacy_contact_email' => (string) ($settings?->privacy_contact_email ?? $settings?->contact_email ?? ''),
            'inquiry_retention_days' => (int) ($settings?->inquiry_retention_days ?? 365),
            'history' => StorePolicyVersion::where('store_id', $store->id)->orderByDesc('version')->limit(50)->get()
                ->map(fn ($v) => ['version' => (int) $v->version, 'created_at' => $v->created_at?->toIso8601String(), 'actor_id' => $v->actor_id ? (int) $v->actor_id : null])
                ->values()->all(),
        ];
    }

    public function saveDraft(Store $store, array $data, bool $admin): void
    {
        DB::transaction(function () use ($store, $data, $admin) {
            $this->profile($store);
            $profile = StorePolicyProfile::where('store_id', $store->id)->lockForUpdate()->firstOrFail();
            $this->assertLock($profile, (int) $data['lock_version']);

            $published = $this->publishedSnapshot($store);
            $base = $profile->draft ?: [
                'template_revision' => $published['template_revision'],
                'core_documents' => $published['core_documents'],
                'documents' => $published['documents'],
                'privacy_contact_email' => $published['privacy_contact_email'] ?? null,
            ];

            // Shared platform clauses are editable by Superadmin only.
            $core = ($admin && isset($data['core_documents'])) ? $this->normalize($data['core_documents']) : $this->normalize($base['core_documents']);

            $profile->forceFill([
                'draft' => [
                    'template_revision' => (int) $base['template_revision'],
                    'core_documents' => $core,
                    'documents' => $this->normalize($data['documents']),
                    'privacy_contact_email' => $data['privacy_contact_email'] ?? null,
                ],
                'draft_updated_at' => now(),
                'lock_version' => $profile->lock_version + 1,
            ])->save();
        });
    }

    public function publish(Store $store, int $lockVersion, int $actorId): int
    {
        return DB::transaction(function () use ($store, $lockVersion, $actorId) {
            $this->profile($store);
            $profile = StorePolicyProfile::where('store_id', $store->id)->lockForUpdate()->firstOrFail();
            $this->assertLock($profile, $lockVersion);
            abort_if(empty($profile->draft), 422, 'There is no draft to publish.');

            $next = ((int) StorePolicyVersion::where('store_id', $store->id)->max('version')) + 1;
            $d = $profile->draft;
            StorePolicyVersion::create([
                'store_id' => $store->id,
                'version' => $next,
                'template_revision' => (int) ($d['template_revision'] ?? 1),
                'core_documents' => $d['core_documents'],
                'documents' => $d['documents'],
                'privacy_contact_email' => $d['privacy_contact_email'] ?? null,
                'actor_id' => $actorId,
            ]);
            if (! empty($d['privacy_contact_email'])) {
                DB::table('store_settings')->where('store_id', $store->id)->update(['privacy_contact_email' => $d['privacy_contact_email']]);
            }
            $profile->forceFill(['draft' => null, 'draft_updated_at' => null, 'lock_version' => $profile->lock_version + 1])->save();

            return $next;
        });
    }

    public function setOwnerCanEdit(Store $store, int $lockVersion, bool $allowed): bool
    {
        return DB::transaction(function () use ($store, $lockVersion, $allowed) {
            $this->profile($store);
            $profile = StorePolicyProfile::where('store_id', $store->id)->lockForUpdate()->firstOrFail();
            $this->assertLock($profile, $lockVersion);
            $old = (bool) $profile->owner_can_edit;
            $profile->forceFill(['owner_can_edit' => $allowed, 'lock_version' => $profile->lock_version + 1])->save();

            return $old;
        });
    }

    // ----------------------------------------------------------------- helpers

    private function assertLock(StorePolicyProfile $profile, int $given): void
    {
        abort_unless((int) $profile->lock_version === $given, 409, 'These policies changed since you opened them. Reload and try again.');
    }

    private function settingsEmail(Store $store): ?string
    {
        $settings = $store->settings;

        return $settings?->privacy_contact_email ?: $settings?->contact_email;
    }

    private function versionSnapshot(Store $store, StorePolicyVersion $v): array
    {
        return $this->snapshot($store, (int) $v->version, $v->created_at?->toIso8601String() ?? self::FALLBACK_DATE, (int) $v->template_revision, $this->normalize($v->core_documents ?? []), $this->normalize($v->documents ?? []), $v->privacy_contact_email);
    }

    private function snapshot(Store $store, int $version, string $publishedAt, int $revision, array $core, array $documents, ?string $email): array
    {
        return [
            'version' => $version,
            'published_at' => $publishedAt,
            'template_revision' => $revision,
            'core_documents' => $core,
            'documents' => $documents,
            'privacy_contact_email' => $email,
            'store_name' => $store->name,
        ];
    }

    /**
     * Starting text only. It is a placeholder baseline, not legal advice, and
     * must be reviewed by qualified counsel before production use. Superadmin
     * can replace it from the dashboard without a deploy.
     */
    public function builtInDefaults(): array
    {
        $b = fn (string $type, string $text, bool $bold = false) => ['type' => $type, 'line_spacing' => 1.5, 'runs' => [['text' => $text, 'bold' => $bold]]];

        return [
            'core_documents' => [
                'terms' => [
                    $b('heading', 'Terms & Conditions'),
                    $b('paragraph', 'This storefront is a catalog. Product information, prices and availability shown here are provided by {{store_name}} and may change without notice.'),
                    $b('paragraph', 'Submitting an inquiry is not a purchase. Any sale is agreed directly between you and {{store_name}}.'),
                ],
                'privacy' => [
                    $b('heading', 'Privacy Notice'),
                    $b('paragraph', 'When you send an inquiry, the details you enter are delivered to {{store_name}} so it can reply to you.'),
                    $b('paragraph', 'Inquiry records are kept for {{retention_days}} days unless a longer period is required by law.'),
                ],
                'cookies' => [
                    $b('heading', 'Cookie Notice'),
                    $b('paragraph', 'This storefront stores a random anonymous identifier in your browser only if you allow analytics or external media. You can change your choice at any time.'),
                ],
            ],
            'documents' => [
                'terms' => [$b('paragraph', 'Store-specific terms such as payment, delivery and return arrangements can be added by {{store_name}} here.')],
                'privacy' => [$b('paragraph', 'Questions about your personal data can be sent to {{privacy_email}}.')],
                'cookies' => [],
            ],
        ];
    }
}
