<img src="docs/branding/icon.svg" alt="Studstash icon" width="96" align="right">

# Studstash

Studstash keeps the building instructions of your brick sets on your own disk. Type a set number,
and it downloads the PDF booklets and the product picture; then you browse, search and open them
from a simple picture grid, on any device in your home network. It is for families and collectors
who want the manuals at hand when the paper booklet is gone, and who do not want an account, a
cloud or a database for that.

Everything is stored as plain folders and text files on a volume you choose. You can copy, back up,
rename or delete sets with normal file tools, and nothing else holds your data.

> Studstash is an independent open-source project. It has no relation to the LEGO Group, Nanoblock
> (Kawada), Blocki or any of the sites it fetches from, and is neither endorsed nor supported by
> them. Brand names only say which brick systems and sources it works with.

**Works with:** LEGO building instructions today. Other brick systems (Nanoblock, Blocki, Cobi and
more) are planned, see below.

## What it does today

- **Download by set number.** Paste one or more set numbers, separated by commas. Studstash fetches
  the PDF instructions, thumbnails and a product picture from lego.com.
- **Browse and search.** A grid of cards with live search by number or name.
- **Rename a set** (saved in `name.txt`) and **mark it as sold** (saved in `sold.txt`). Sold sets
  are hidden unless you switch on *Show sold sets*.
- **Links** from each card to the set's pages on LEGO.com, BrickLink, Brickset and Rebrickable.
- **Delete a set** after a confirmation, which removes its folder.
- **Six languages:** English, German, Spanish, French, Hindi and Chinese, chosen from your
  browser's language or the language switcher.
- **No duplicate booklets** when the same instructions exist for several regions.
- **Log view** with the last output of the downloader, and an empty page that tells you what it
  sees when the downloads folder is missing or unreadable.

## Planned

Studstash is growing from a downloader into a local collection manager: adding sets from the
page, simple mode for children, more sources, a local catalog, parts lists, tags and other brick
brands. None of this is built yet. The plan and its status are in
[issue #1](https://github.com/PhilippMundhenk/LegoInstructionsDownloader/issues/1).

## Quick start

Save as `docker-compose.yml`:

```yaml
services:
  studstash:
    image: ghcr.io/philippmundhenk/legoinstructionsdownloader:latest
    ports:
      - "8080:80"
    environment:
      - UID=1000            # user id that owns the folder below
      - GID=1000            # group id that owns the folder below
      # - LEGO_LOCALE=de-de # region used for lego.com downloads
    volumes:
      - ./sets:/downloads   # your sets live here, as plain folders
    restart: unless-stopped
```

```sh
docker compose up -d
```

Open <http://localhost:8080> (or the address of the machine that runs it). The image name is the
repository's name; the product is called Studstash.

Do not expose the page to the internet: it has no login. Use your home network or a VPN, see
[SECURITY.md](SECURITY.md).

### Settings

| Variable | Default | Purpose |
|---|---|---|
| `DOWNLOADS_DIR` | `/downloads` | Where sets are stored inside the container |
| `LEGO_LOG_FILE` | `/var/log/lego.log` | The log shown by *View log* |
| `LEGO_LOCALE` | | Region for lego.com, for example `de-de` |
| `UID` / `GID` | `1000` | User the web process runs as; it must own the mounted folder |

Studstash is moving to `STUDSTASH_` names for its own settings (`STUDSTASH_DOWNLOADS_DIR`,
`STUDSTASH_LOG_FILE`, `STUDSTASH_LOCALE`) and will keep accepting the names above
([#9](https://github.com/PhilippMundhenk/LegoInstructionsDownloader/issues/9)). Folders created
by earlier versions keep working.

`?lang=en|de|es|fr|hi|zh` forces the language; it is remembered in a cookie (`lang`). The cookie
`show_sold` remembers the *Show sold sets* switch.

## Your data on disk

One folder per set, named after the set number:

```
sets/
  31099/
    name.txt          your own name for the set (wins over the downloaded one)
    sold.txt          present when the set is sold; contains the date
    31099_Prod.jpg    product picture
    6308552.pdf       building instructions
    6308552.png       thumbnail of the booklet
    data.json         what the source reported about the set
```

Marking a set as sold writes `sold.txt`, unmarking removes it, renaming writes `name.txt`; the
downloaded files are never changed. You can do the same by hand with `touch` and `rm`.

## Documentation

- [docs/BRANDING.md](docs/BRANDING.md): name, icon, colours (light and dark), tone
- [docs/DESIGN.md](docs/DESIGN.md): goal, how it works, decisions, open questions
- [SECURITY.md](SECURITY.md): reporting a vulnerability, deployment notes
- [CONTRIBUTING.md](CONTRIBUTING.md): how to work on it, checks, pull requests
- [CHANGELOG.md](CHANGELOG.md): what changed in each version

Status: early; the downloader works, the collection manager is planned. Questions and problems:
[GitHub issues](https://github.com/PhilippMundhenk/LegoInstructionsDownloader/issues).

## Credits

- Planned: set, part and colour data from the free CSV downloads of
  [Rebrickable](https://rebrickable.com/downloads/) (issue #18), credited in the page and here as
  their terms require.
- Building instructions and pictures are downloaded from the manufacturer's site for your own use;
  they belong to their owners.

## License

[MIT](LICENSE)
