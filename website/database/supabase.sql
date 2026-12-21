-- Run once in Supabase (SQL Editor) to receive copies of the website forms.
-- Already done in the project "The Spiritual Shop". Kept here for reference or a new project.
create table public.form_submissions (
  id uuid primary key default gen_random_uuid(),
  form_type text not null check (form_type in ('contact','newsletter','customer_registration','pandit_registration','pandit_booking','order','support','review','connection_test')),
  name text check (char_length(name) <= 200),
  email text check (char_length(email) <= 254),
  phone text check (char_length(phone) <= 30),
  message text check (char_length(message) <= 5000),
  reference text check (char_length(reference) <= 100),
  details jsonb not null default '{}'::jsonb check (jsonb_typeof(details) = 'object' and pg_column_size(details) < 32000),
  submitted_at timestamptz not null default now(),
  created_at timestamptz not null default now()
);
create index form_submissions_submitted_idx on public.form_submissions (submitted_at desc);
create index form_submissions_type_idx on public.form_submissions (form_type, submitted_at desc);

-- The website key may add rows. It cannot read, change or delete them.
alter table public.form_submissions enable row level security;
revoke all on public.form_submissions from anon, authenticated;
grant insert on public.form_submissions to anon;
create policy "Website can add submissions" on public.form_submissions
  for insert to anon
  with check (form_type is not null and submitted_at <= now() + interval '1 day');