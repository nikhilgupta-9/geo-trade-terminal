# Jobs (PHP CLI scripts)

Scripts in this folder run from the command line or from Hostinger cron,
never from a browser (each one exits if `PHP_SAPI` is not `cli`, and
`.htaccess` blocks the folder).

## import_cbic_tariff.php: the full Customs Tariff, all chapters

Loads every 8-digit tariff item of the Customs Tariff of India into
`hs_codes`, with its Basic Customs Duty into `duty_rates`. It is safe to
run again whenever CBIC updates the tariff: unchanged lines are skipped,
and a changed rate closes the old row (status `superseded`) and adds a new
one, so the history stays.

### 1. Get the tariff files from CBIC

The official source is CBIC's Customs Tariff, chapter by chapter:
cbic.gov.in, then Customs, then "Tariff" under "Tariff, Drawback Schedule".
Download every chapter PDF (1 to 98, chapter 77 is reserved) into one
folder, for example `~/cbic-tariff-2026-12/`. Note the "updated up to"
date CBIC prints with the tariff: that is `--source-date`.

If you have the tariff as a spreadsheet instead, save it as CSV with the
columns `tariff_item, description, unit, standard_rate, preferential_rate`.

### 2. Dry run (writes nothing)

```
php jobs/import_cbic_tariff.php --dir=~/cbic-tariff-2026-12 \
    --source-label="CBIC Customs Tariff" --source-date=2026-12-01 \
    --report=tariff-report.json
```

PDFs need `pdftotext` (poppler-utils). Hostinger shared hosting does not
have it, so run the dry run and the import on your own computer, pointing
`config/config.php` (or the DB_* environment variables) at the database.
Or convert once with `pdftotext -layout chapter01.pdf chapter01.txt` and
pass the `.txt` files.

The output tells you how many items were parsed, which chapters are still
missing, and every line it could not read. Check a few rates against the
PDF before going further.

### 3. Apply

Add `--apply`. Do this on a local or staging database first. Running it
against the live database changes what the public calculator shows, so do
that only when you have checked the dry run.

### IGST

IGST is not part of the Customs Tariff schedule; it comes from the IGST
rate notification (Notification 1/2017-Integrated Tax (Rate), as amended).
Until an IGST file is loaded, imported lines have no IGST and the
calculator says "IGST not verified" and lets the user type it.

To load IGST, pass `--igst-csv=FILE` with columns
`hs_prefix, igst_rate, source_ref` (prefix of 2 to 8 digits; the longest
matching prefix wins, the way the IGST schedule is written).

### What this does not cover yet

- Exemption notifications (mainly Notification 50/2017-Customs) that give
  a lower effective BCD than the tariff rate. The calculator shows the
  tariff ("standard") rate and says so.
- AIDC and SWS exemptions: SWS is taken as 10% of BCD and AIDC as 0.
- Specific duties ("Rs. 1500 per kg"): stored as text; the calculator
  shows them but does not add them, since it has no quantity yet.
