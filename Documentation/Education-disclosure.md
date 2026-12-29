# Education disclosure

The public entry point `/sveden/education` still redirects to `/sveden/education.html`. Nginx serves the last successful snapshot. If it is missing, the existing temporary redirect leads to the dynamic Neos page at `/about/sveden/education.html`.

## Editing

The education page assembles content from other documents. Follow «Источник» to the source listing (`eduOp`) to edit the specialty and profile cells. «Открыть программу» opens the corresponding study program in the same Neos workspace for its document collections. In-place editing omits those collections. Use the published-page preview for the full table. Draft changes remain private.

## Refresh and recovery

Publishing to live under the study or disclosure trees touches a pending file. The editor never waits for a page render. The existing minute job checks for pending work, an interrupted refresh or a missing public file. The hourly job still runs unconditionally for other dependencies and scheduled changes. Multiple publishes coalesce. A nonblocking lock limits generation to one worker. There are no database triggers.

The worker requests the dynamic page on loopback. It requires HTTP 200, a complete public document, matching study plan and course row counts, and signed links with metadata. These checks catch common failures but cannot establish content accuracy. A validation or network failure keeps the last successful response and requests a retry. Nginx serves a symlink to the atomically replaced `Data/Persistent/education.html`. On container replacement, the next refresh restores the link before contacting Neos.

Run as the web user in `/data/www` after a release or to force a refresh.

```sh
./cron-hourly
ls -l Web/sveden/education.html Data/Persistent/education*
curl -fsS http://127.0.0.1/sveden/education.html | cmp - Data/Persistent/education.html
```

Check cron errors and investigate a stale snapshot or repeated retries. The last successful page can still include a document that has since been withdrawn. For an urgent removal, verify the dynamic page first, remove the public symlink **and** the persistent HTML while the worker is stopped, then regenerate and verify the public URL. Keep the signing key and document mounts unchanged.

## Acceptance

Run `php Build/Tests/education-cache.php` for the file and failure cases. On a disposable site, edit a source heading, reload the draft, check it stays private and publish. Run `./cron-minutely` and check both URLs. Restore and republish. Compare the 15 disclosure pages using the procedure in [the disclosure QA report](Neos-8.4-sveden-qa.md), including signed link payloads, tables, itemprop attributes and representative PDF downloads.
