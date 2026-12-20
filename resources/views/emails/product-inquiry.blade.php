Hello {{ $details['store_name'] }},

You received a product inquiry from your ShineKatalog storefront.

Product: {{ $details['product_name'] }}
Variation: {{ $details['variation_name'] }}
Price: {{ $details['currency_symbol'] }}{{ number_format((float) $details['price'], 2) }}

Customer: {{ $details['customer_name'] }}
Customer email: {{ $details['customer_email'] }}

Message:
{{ $details['message'] }}

Reply to this email to answer {{ $details['customer_name'] }} directly.
