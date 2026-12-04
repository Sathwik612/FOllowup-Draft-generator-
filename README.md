# Lumos Follow-Up Email Generator (OH · TX · IN · MO · CO · KY · MI · MS · CA · CT)

A single-file browser tool that turns a leads CSV export into a **Brevo-ready CSV** of
personalized, state-correct quote follow-up emails — one unique email per lead, with its
own subject line, colour scheme, and message wording.

Everything runs locally in the browser. **No lead data is uploaded anywhere.**

---

## What it does

1. You paste or upload a leads CSV.
2. You pick a **follow-up stage** (FL 1–FL 5) and a **signature** (Amelia Collins /
   Kaitlyn Kristy / Patricia Williams).
3. It builds, for each lead:
   - a **subject line**, **preheader**, Brevo-ready **HTML email**, and a **plain-text** version;
   - resources matched to the lead's **state** (OST, STAAR, ILEARN, MAP, CMAS, KSA,
     M-STEP, MAAP, CAASPP, Smarter Balanced);
   - the **latest quote number** when several are listed (the last one);
   - a rotating **colour scheme** so no two consecutive emails look alike.
4. You **Download CSV** and import it into Brevo.

---

## How to use

1. Open the tool (see **Hosting** below, or just double-click `index.html`).
2. **Paste** your leads CSV into the top box, or click **Upload CSV file**
   (accepts `.csv`, `.txt`, `.tsv`).
3. Choose the **Follow-up stage** and the **Signature** for this batch.
   - Signature fields (name / email / phone / Calendly) prefill from the dropdown and are editable.
4. Click **Generate emails →**.
5. Review the **Rows** table (flags) and the live **Preview**.
6. Click **Download CSV** — the file is named per stage, e.g. `Follow-up_FL2_Emails_With_HTML.csv`.

### Review flags

| Flag | Meaning |
|------|---------|
| **READY** | Good to send. |
| **CHECK** | Verify the bullets/quote against the actual quote (e.g. print-only product, "Starter" add-on, high-school EOC coverage, blank product, unsupported state). |
| **HOLD** | Fix the first name before sending (missing or just an initial). |

Auto-notes also flag ALL-CAPS name fixes and "N leads share this district: coordinate calls".

### Follow-up stages (tone)

- **FL 1 — First touch:** warm, low-pressure.
- **FL 2 — Helpful recap:** highlights in one place (the original tone).
- **FL 3 — Value & results:** leads with outcomes and the test-season clock.
- **FL 4 — Direct:** asks for a yes / no / changes decision.
- **FL 5 — Final:** last call, "I'll close this out unless you'd like to keep it open."

---

## Input CSV

The header row is read by **column name**, so column order doesn't matter. Recognized columns:

| Purpose | Accepted header(s) |
|---------|--------------------|
| First name | `First Name`, `FirstName` |
| School | `Company`, `Landed School`, `School` |
| District | `School District`, `District` |
| Lead type | `Lead Type` |
| Product | `Product` (e.g. `tB |##| 360` → `tB + 360`) |
| Quote number | `Quote #`, `Quote` (last one wins if several) |
| Quote value (optional) | `Quote Value` |
| State | `State`, `STATE`, `Choose Your State` |
| Email | `Primary Email`, `Email` |

Unrecognized or extra columns are ignored.

## Output CSV columns

`#, Status, Notes, FirstName, Landed School, District, Email, Product, Quote #, Subject,
Preheader, Email HTML (paste into Brevo), Email body (plain text)`

---

## Hosting on GitHub Pages (optional, gives a live link)

1. Create a repo and add `index.html` + `README.md`.
2. Repo **Settings → Pages → Source → Deploy from a branch** → `main` / `/ (root)` → **Save**.
3. After ~1 minute your tool is live at
   `https://<your-username>.github.io/<repo-name>/`.

> Inside Claude's artifact viewer the download uses Claude's file-save prompt; on GitHub
> Pages (or when you open `index.html` locally) it falls back to a normal browser download.
> Both work.

To update the tool later, re-upload the new `index.html` and Pages redeploys automatically.

---

## Auto-sending through SiteGround (optional)

The `sender/` folder holds a small PHP app (`send.php`) that runs **on your SiteGround
account**, reads the generated CSV, and sends each email over SMTP — saving a copy to your
**Sent** folder. It has a dry-run mode, throttling, and skips HOLD rows. See
[`sender/SENDING.md`](sender/SENDING.md) for setup. (The browser tool can't send email
itself — that has to happen server-side.)

## Notes

- New-state bullets use safe, product-level claims (aligned to the state standards, mirrors
  the test format, dashboards, AI practice) rather than state-specific details like exact
  calculator policies. High-school leads are flagged **CHECK** to confirm EOC coverage.
- "Surname-as-first-name" cases (e.g. a first-name field that's really a last name) are **not**
  auto-flagged, to avoid false positives on real names like "Blake" or "Brown".
- This is an internal sales tool for Lumos Learning leads. Keep lead CSVs out of the repo.
