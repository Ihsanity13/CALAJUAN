# Calajuan's emails

The site sends two emails, both written in `app/Providers/AppServiceProvider.php`:

| Email | When | Link |
|---|---|---|
| Reset your Calajuan password | "Forgot password?" on the website or in the app | `/reset-password/{token}`, works **60 minutes**, once |
| Confirm your email for Calajuan | Signing up, changing email, "Send it again" | `/email/verify/{id}/{hash}`, signed, works **3 days** |

Until a visitor confirms, they can browse, but saving places, saving plans and writing
reviews send them to "Confirm your email" (website) or answer `403` (app). Accounts made
before this feature count as confirmed (migration `2026_12_09_000000_count_existing_accounts_as_confirmed`).

If the email service is down, signing up still works: the error is logged and
"Send it again" retries. "Forgot password?" always gives the same answer, so it never
tells anyone whether an email has an account.

## Locally

`MAIL_MAILER=log` (the default in `.env.example`): nothing is sent. The emails, links
included, are written to `storage/logs/laravel.log`.

## In production: Brevo

Render's free plan blocks the SMTP ports, so the emails go through
[Brevo](https://www.brevo.com)'s web API over HTTPS (free: 300 emails a day).

1. Sign up at brevo.com.
2. **Senders, domains & dedicated IPs > Senders > Add a sender**: the Gmail address the
   emails come from. Brevo emails it a code; confirm it.
3. **SMTP & API > API keys > Generate a new API key**. Copy it (it's shown once).
4. Put the settings in `.env.production` and in Render (**Environment**):

   ```
   MAIL_MAILER=brevo
   BREVO_API_KEY=<the key>
   MAIL_FROM_ADDRESS=<the sender from step 2>
   MAIL_FROM_NAME=Calajuan
   ```

5. Test it: on the live site, use "Forgot password?" with your own account.
   Brevo's **Transactional > Logs** shows every email and whether it arrived.

Emails sent from a Gmail address through Brevo can land in Spam at first; the
"Confirm your email" page tells people to look there. A domain of your own,
verified in Brevo, fixes that later.
