-- Mobile-app bearer tokens for the customer (Flutter) app.
-- Customer auth tokens are issued by /admin-web/api/auth/login.php and verified
-- on every protected mobile request. Admin (PHP) auth still uses session cookies.

CREATE TABLE IF NOT EXISTS public.user_api_tokens (
    id          uuid        DEFAULT gen_random_uuid()       NOT NULL,
    user_id     uuid                                        NOT NULL,
    token_hash  varchar(128)                                NOT NULL,
    created_at  timestamp   DEFAULT CURRENT_TIMESTAMP       NULL,
    expires_at  timestamp                                   NULL,
    last_used_at timestamp                                  NULL,
    revoked_at  timestamp                                   NULL,
    CONSTRAINT user_api_tokens_pkey       PRIMARY KEY (id),
    CONSTRAINT user_api_tokens_token_key  UNIQUE (token_hash),
    CONSTRAINT user_api_tokens_user_fkey  FOREIGN KEY (user_id)
        REFERENCES public.users(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS user_api_tokens_user_idx
    ON public.user_api_tokens (user_id);

ALTER TABLE public.user_api_tokens OWNER TO postgres;
GRANT ALL ON TABLE public.user_api_tokens TO postgres;
