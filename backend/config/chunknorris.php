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

    /** Score cosine mini pour retenir un chunk (SQLite / filtre post-VECTOR). */
    'rag_min_score' => is_numeric(env('RAG_MIN_SCORE'))
        ? max(0.0, (float) env('RAG_MIN_SCORE'))
        : 0.15,

    /*
    | fake = CI / sans clés (Fake* + orchestration)
    | http = EMBED_* + LLM_* OpenAI-compatible
    | Le pôle IA peut binder ses propres classes sur les contracts.
    */
    'ai' => [
        'driver' => strtolower((string) env('AI_DRIVER', 'fake')),
    ],

    'embed' => [
        'provider' => env('EMBED_PROVIDER'),
        'api_url' => env('EMBED_API_URL'),
        'api_key' => env('EMBED_API_KEY'),
        'model' => env('EMBED_MODEL'),
    ],

    'llm' => [
        'provider' => env('LLM_PROVIDER'),
        'api_url' => env('LLM_API_URL'),
        'api_key' => env('LLM_API_KEY'),
        'model' => env('LLM_MODEL'),
    ],

    'chunking' => [
        'size' => is_numeric(env('CHUNK_SIZE')) ? max(64, (int) env('CHUNK_SIZE')) : 800,
        'overlap' => is_numeric(env('CHUNK_OVERLAP')) ? max(0, (int) env('CHUNK_OVERLAP')) : 100,
    ],

    'signup_bonus_credits' => is_numeric(env('SIGNUP_BONUS_CREDITS'))
        ? max(0, (int) env('SIGNUP_BONUS_CREDITS'))
        : 20,

    'documents' => [
        'max_upload_kb' => is_numeric(env('DOCUMENTS_MAX_UPLOAD_KB'))
            ? max(1, (int) env('DOCUMENTS_MAX_UPLOAD_KB'))
            : 10_240,
    ],

    'billing' => [
        'invoice_prefix' => env('BILLING_INVOICE_PREFIX', 'CN'),
        'default_tax_regime_code' => env('BILLING_DEFAULT_TAX_REGIME_CODE', 'FR_STANDARD_20'),
        'facturx_profile' => env('BILLING_FACTURX_PROFILE', 'en16931'),
        'seller' => [
            'name' => env('BILLING_SELLER_NAME', 'ChunkNorris SAS'),
            'address' => env('BILLING_SELLER_ADDRESS', '42 avenue de la République'),
            'city' => env('BILLING_SELLER_CITY', 'Paris'),
            'postal_code' => env('BILLING_SELLER_POSTAL_CODE', '75011'),
            'country' => env('BILLING_SELLER_COUNTRY', 'FR'),
            'siret' => env('BILLING_SELLER_SIRET', '90123456700018'),
            'vat_number' => env('BILLING_SELLER_VAT_NUMBER', 'FR90901234567'),
            'legal_form' => env('BILLING_SELLER_LEGAL_FORM', 'SAS'),
            'rcs' => env('BILLING_SELLER_RCS', 'Paris B 901 234 567'),
            'share_capital' => env('BILLING_SELLER_SHARE_CAPITAL', '10 000 EUR'),
            'email' => env('BILLING_SELLER_EMAIL', 'facturation@chunknorris.local'),
            'phone' => env('BILLING_SELLER_PHONE', '+33 1 84 80 00 00'),
            'website' => env('BILLING_SELLER_WEBSITE', 'https://chunknorris.local'),
            'ape' => env('BILLING_SELLER_APE', '6201Z'),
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
