# Download queue

Downloads that take a while or come in numbers go through a persistent queue (#32): the sets of an
import (#28), the backfill of existing sets (#49) and the add dialog when it sends several numbers
with `queue=1`. A single number from the dialog is still downloaded by the request itself, so the
child waits only for its own set.

## Jobs

One text file per job in `<data>/queue/<id>.txt` (`<id>` is `YYYYMMDDHHMMSS-<6 hex>`):

    set: lego/10001
    origin: add            add, backfill, import, wishlist or repair
    source:                one source of the chain; empty: all of them
    state: queued          queued, running, done or failed
    attempts: 0
    next_at: 1796500000    not before (epoch seconds); set after a failed attempt
    phase: files           lookup, files or storing while running
    done: 2                files done of `total`
    total: 8
    result: ok             ok or no_instructions when done
    error: ...
    created: 2026-12-06T10:00:00Z
    updated: 2026-12-06T10:00:07Z

A set has at most one waiting or running job; adding it again returns that job.

## Worker

`php bin/queue.php [data folder]` runs the jobs one at a time and ends when nothing is waiting. The
app starts it after a job was added, `start.sh` at container start and every hour. Only one worker
runs per data folder (`locks/queue.lock`). At its start a job that was `running` when the container
stopped is put back in line, so a restart resumes where it was.

A failed attempt is tried again after 30 s, 2 min, 10 min and 1 h; then the job is `failed`. "No
source knows this set" fails at once unless the message names a server error or an unreachable
source. Done jobs are deleted after an hour, failed ones after a week; advanced mode can retry or remove
them on the status page (`api.php?action=queue_retry` / `queue_remove`, `job` is an id, `all` or
`finished`). `queue.autostart` in `config.json` (`STUDSTASH_QUEUE_AUTOSTART`) switches off the
start of the worker by the app (run `bin/queue.php` yourself then).

The backfill puts `queued` in its state file `backfill.tsv` for a set it handed over; the worker writes
the outcome (`done`, `missing` or `error`) there when the job ends.

While no set waits, the worker fetches the MOCs of the owned sets from Rebrickable when an API key
is set (#144, `RebrickableMocs::sync()`): five lists at a time, then it looks at the queue again, so a
set added meanwhile is not held up. The *Build* page starts the worker when lists are missing.

The same idle time answers BrickLink part numbers that differ from Rebrickable's (#162, `PartNumbers`).
The part picker's search starts the worker when a number matches no part and a key is set; the number
waits in `part-numbers-wanted.txt` and the worker asks `lego/parts/?bricklink_id=` (with
`inc_part_details=1`, so `external_ids` list every BrickLink number of the part), five numbers at a time.
Answers are kept in `part-numbers.tsv` (`bricklink`, `part`, `source` `import` or `api`, `date`; part `-`
means Rebrickable has no such part and is asked again after 30 days). A failed call is shown for an hour
(`part-numbers-error.txt`). Pairs also come from a BrickLink XML import whose item has the
REMARKS `Rebrickable part <number>` (docs/import.md); an import is never overwritten by the API.

## API for the add dialog (#57)

- `POST api.php?action=download` with `set_id=10001,10002` and `queue=1` answers at once:
  `{ok, queued: true, jobs: {"lego/10001": "<job id>", …}, already_queued: [...]}`. Owned sets
  (`only_new=1`) and numbers with several variants are refused with 409 as before, nothing is queued then.
- `GET api.php?action=progress&set_id=lego/10001` while a download of that set runs (queued or
  not): `{ok, id, active, phase, done, total}`; `phase` is `lookup`, `files` or `storing`, `done` and `total`
  count files. `active` is false when nothing runs. Stored in `cache/progress/<brand>-<number>.txt`.
- `GET api.php?action=queue`: `{ok, running, counts: {queued, running, done, failed}, jobs: [{id, set,
  origin, state, attempts, next_at, phase, done, total, result, error, created, updated}]}`, waiting and
  running jobs first. Allowed in simple mode (read only).

## The add dialog with several numbers (#116)

One number is downloaded by the request itself, as before. With two or more numbers the dialog sends one
`download` request with `queue=1` and `only_new=1`. Owned sets (409 `owned`) are named and left out, an invalid
number is named and left out, and a number with several variants (409 `needs_choice`) shows the choice before
anything is queued; the rest goes on. After that the dialog polls `action=queue` every 0.7 s and lists every
set (`Set 10002: 2 of 7 files`, `waiting`, `done`, or the plain failure message). A job that is `done` is added
(`no_instructions` is kept with its name), a job that is `failed` or waits for a retry is reported and its number
stays in the box. The dialog stays locked until every set is finished, then reloads with the new cards
highlighted.

## Plain messages and Ignore (#132)

`GET api.php?action=queue` has one job per set (the most urgent, the newest of equals; a success removes
older failed jobs of the set) and adds `number`, `name`, `exists`, `ignored`, `reason` and the LEGO.com and
Rebrickable links to every job. `reason` is one of `waiting`, `running`, `retry`, `done`, `no_instructions`,
`unknown`, `unreachable`, `partial`, `failed`; the status page turns it into a sentence and keeps the
technical `error` as a tooltip. A set in this list is left out of the list of sets with problems.

`POST api.php?action=ignore` (and `unignore`, advanced mode) with `set_id` writes or removes
`instructions_ignored: <date>` in `set.txt` and removes the waiting and failed jobs of the set. Only
sets in the collection can be ignored; the backfill does not ask the sources for them again.
