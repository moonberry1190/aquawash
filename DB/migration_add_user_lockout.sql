-- One-time: add a temporary auto-lockout timestamp to users.
-- When disabled_until IS NULL or <= NOW(), the user is treated as active.
-- When disabled_until > NOW(), the user is temporarily locked out
-- (set by /api/customer/bookings/cancel.php on cancel-abuse:
--  3 cancellations within 1 hour -> 24h lockout).
ALTER TABLE public.users
  ADD COLUMN IF NOT EXISTS disabled_until timestamp NULL;

COMMENT ON COLUMN public.users.disabled_until IS
  'When set and > NOW(), user is temporarily locked out. Clears automatically (no cron) because checks evaluate against NOW().';

-- Narrow partial index: only rows with a live lockout pay the index cost.
CREATE INDEX IF NOT EXISTS users_disabled_until_idx
  ON public.users (disabled_until)
  WHERE disabled_until IS NOT NULL;
