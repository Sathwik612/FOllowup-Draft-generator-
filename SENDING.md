# Auto-sending the emails through SiteGround

The generator makes a **CSV**. This `sender/` app runs **on your SiteGround account**,
reads that CSV, and sends each email through your mailbox over SMTP — saving a copy to the
**Sent** folder so it's recorded in webmail.

> The browser generator can't send email itself (browsers can't speak SMTP). Sending must
> run server-side, which is what `send.php` does.

## What you need

- A SiteGround mailbox to send from (e.g. `kaitlyn.kristy@yourdomain.com`).
- Its SMTP details: **Site Tools → Email → Accounts → ⋮ → Mail Configuration → Manual Settings**.
  - Outgoing server (often `mail.yourdomain.com` or `secureXXX.sgcpanel.com`)
  - Port **465 (SSL)** or **587 (STARTTLS)**, authentication **on**, username = full address.

## Set-up (once)

1. Upload the `sender/` folder to your SiteGround site (File Manager or SSH), e.g. under a
   private, password-protected directory — **not** a public URL anyone can hit.
2. Install PHPMailer. With SSH in that folder:
   ```bash
   composer require phpmailer/phpmailer
   ```
   (No SSH? Download PHPMailer, put it in `sender/vendor/`, or install Composer via Site Tools → Devs → SSH.)
3. Open `send.php` and fill in the **CONFIG** block: SMTP host/port/secure, `SMTP_USER`,
   `SMTP_PASS`, and `FROM_EMAIL` (**must equal** `SMTP_USER`), `FROM_NAME`, and a strong `SECRET`.
4. Leave `TEST_MODE => true` for the first run.

## Send

**From the browser (easiest):**
1. Visit `https://yourdomain.com/<private-path>/send.php`.
2. Enter the password, choose the CSV the generator downloaded.
3. Leave "send for real" unticked first → you get a **dry-run** table showing exactly who
   would receive what. Review it.
4. Tick **send for real** and submit. Results show SENT / ERROR per row, and each sent
   message is copied to your Sent folder.

**From the command line / cron:**
```bash
php send.php Follow-up_FL2_Emails_With_HTML.csv
```
Set `TEST_MODE => false` in the config to send for real. A `send-log.txt` records every run.

## It only sends safe rows

- **HOLD** rows are always skipped (no valid name).
- By default only **READY** rows send. Add `'CHECK'` to `SEND_STATUSES` once you've reviewed them.
- Invalid email addresses are skipped.

## Stay within limits (important)

- SiteGround allows **400 emails/hour** (StartUp & GrowBig) or **800/hour** (GoGeek & Cloud).
  The script throttles (`DELAY_SECONDS`, default 8s ≈ 450/hr pace) and hard-stops at
  `HOURLY_CAP` (default 350). For bigger batches, split across hours or days.
- SiteGround's built-in mail isn't meant for high-volume marketing — for large sends,
  use SiteGround Email Marketing or an SMTP relay (Brevo, Postmark, SendGrid) instead and
  point `SMTP_HOST`/credentials at that relay. The CSV format is the same.

## So it lands in the inbox (deliverability)

Set these DNS records for your sending domain (SiteGround DNS or your DNS host):
- **SPF** — authorize SiteGround's mail servers to send for your domain.
- **DKIM** — enable in Site Tools → Email → Authentication; add the published record.
- **DMARC** — a basic `v=DMARC1; p=none; rua=mailto:you@yourdomain.com` to start.

Without these, mailbox providers may route your mail to spam.

## Compliance

For commercial email, add a postal address and an opt-out to every message (set `FOOTER_HTML`
in the config). Honor opt-outs. This keeps you on the right side of CAN-SPAM and improves
deliverability.

## Security

- Protect `send.php` behind HTTP auth or a private path — it can send mail.
- Keep mailbox credentials out of any public repo. Don't commit a filled-in `send.php`.
