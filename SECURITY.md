# Security

## Reporting a vulnerability

Please do not open a public issue for security problems. Use GitHub's private vulnerability
reporting on this repository ("Security" tab, "Report a vulnerability"). You should get a first
response within a week.

## Deployment notes

- Studstash has no login. Anyone who can reach the page can add, rename, mark and delete sets, and
  read the log. Run it on your home network or behind a VPN or a reverse proxy with
  authentication and HTTPS; do not forward its port to the internet.
- The downloads folder is the only place it writes sets to. Mount it from a folder you back up;
  the web process runs as the `UID`/`GID` you set, so that user needs write access to it.
- Set numbers are validated before they are used in a path or a command, and the downloader is
  called with arguments, never through a shell string built from user input. Delete, rename and
  sold operate only inside the downloads folder.
- The log can contain the set numbers you downloaded and the addresses it fetched from; it
  contains no credentials. Keep it as private as the collection itself.
- Studstash fetches from public websites only. It sends no data about you or your collection to
  anyone; the only outgoing requests are the downloads you start.
