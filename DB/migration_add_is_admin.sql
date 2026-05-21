-- One-time: add admin flag for users (required by admin PHP login).
ALTER TABLE public.users
  ADD COLUMN IF NOT EXISTS is_admin boolean NOT NULL DEFAULT false;

COMMENT ON COLUMN public.users.is_admin IS 'When true, user may sign in to the PHP admin console (single admin expected).';
