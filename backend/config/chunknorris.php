<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Embedding vector dimension
    |--------------------------------------------------------------------------
    |
    | Must match EMBED_MODEL output size. Used by the chunks.embedding VECTOR
    | column (MariaDB). Change only together with a new migration / re-ingest.
    |
    */
    'embed_dim' => is_numeric(env('EMBED_DIM'))
        ? max(1, (int) env('EMBED_DIM'))
        : 1536,

    'rag_top_k' => is_numeric(env('RAG_TOP_K'))
        ? max(1, (int) env('RAG_TOP_K'))
        : 5,

    'signup_bonus_credits' => is_numeric(env('SIGNUP_BONUS_CREDITS'))
        ? max(0, (int) env('SIGNUP_BONUS_CREDITS'))
        : 20,

    'documents' => [
        'max_upload_kb' => is_numeric(env('DOCUMENTS_MAX_UPLOAD_KB'))
            ? max(1, (int) env('DOCUMENTS_MAX_UPLOAD_KB'))
            : 10_240,
    ],

    'billing' => [
        'invoice_prefix' => env('BILLING_INVOICE_PREFIX', 'DM'),
        'default_tax_regime_code' => env('BILLING_DEFAULT_TAX_REGIME_CODE', 'FR_STANDARD_20'),
        'facturx_profile' => env('BILLING_FACTURX_PROFILE', 'en16931'),
        'seller' => [
            'name' => env('BILLING_SELLER_NAME', 'ChunkNorris'),
            'address' => env('BILLING_SELLER_ADDRESS'),
            'city' => env('BILLING_SELLER_CITY'),
            'postal_code' => env('BILLING_SELLER_POSTAL_CODE'),
            'country' => env('BILLING_SELLER_COUNTRY', 'FR'),
            'siret' => env('BILLING_SELLER_SIRET'),
            'vat_number' => env('BILLING_SELLER_VAT_NUMBER'),
            'legal_form' => env('BILLING_SELLER_LEGAL_FORM'),
            'rcs' => env('BILLING_SELLER_RCS'),
            'share_capital' => env('BILLING_SELLER_SHARE_CAPITAL'),
            'email' => env('BILLING_SELLER_EMAIL'),
        ],
    ],

    'frontend_url' => env('FRONTEND_URL', env('APP_URL', 'http://localhost:5173')),

    'stripe' => [
        'secret' => env('STRIPE_SECRET_KEY'),
        'publishable' => env('STRIPE_PUBLISHABLE_KEY'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'success_path' => env('STRIPE_SUCCESS_PATH', '/credits?checkout=success'),
        'cancel_path' => env('STRIPE_CANCEL_PATH', '/credits?checkout=cancel'),
    ],

];
