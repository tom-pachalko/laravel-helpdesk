# Screenshots Guide

Drop PNG captures into this directory using the filenames below (`1440x900` viewport recommended after running `make artisan cmd="migrate --seed"` and `make frontend`). `README.md` already links to these exact paths:

| Filename | Surface & Route | Account / State to Capture |
|----------|-----------------|----------------------------|
| `01-guest-portal.png` | Public Guest Portal — `http://laravel-helpdesk.localhost/` (or `/tickets/track`) | Unauthenticated guest ticket submission form or lookup view (`customer@example.com` + `11111111-1111-4111-8111-111111111111`) |
| `02-customer-portal.png` | Customer Portal — `http://laravel-helpdesk.localhost/portal` | Signed in as `customer@example.com` (`password`), showing ticket list filters, claim form, or a ticket conversation thread |
| `03-staff-ticket-queue.png` | Staff Panel Queue — `http://laravel-helpdesk.localhost/admin/tickets` | Signed in as `admin@example.com` or `agent@example.com` (`password`), showing status/priority/company badges and filters |
| `04-staff-ticket-view.png` | Staff Ticket Workflow — `http://laravel-helpdesk.localhost/admin/tickets/1` | Signed in as `agent@example.com` (`password`), showing public replies, amber internal note, reply/attachment composer, and **Activity** timeline |
