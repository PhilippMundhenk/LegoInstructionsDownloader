# Import an existing collection

`import.php` (advanced mode, footer link) brings in sets you own elsewhere (#28).

| Format | What is read |
| --- | --- |
| Rebrickable CSV | `Set Number` (or `set_num`) and `Quantity` |
| Brickset CSV | `Number` with `NumberVariant`, `SetName`, `Owned`, `Wanted`, `QtyOwned`: owned rows are imported, rows that are only wanted are shown as "on a wish list" and left out, other rows are skipped |
| BrickLink XML | `<ITEM>` with `<ITEMTYPE>S` (other types are skipped), `<ITEMID>`, `<QTY>` or `<MINQTY>`; a DOCTYPE is refused and entities are never expanded |
| Plain list | numbers separated by lines, spaces, commas or semicolons; `6080-1, 2` or `6080 x2` gives two copies |

The format is detected from the first lines; the page lets you choose it. At most 2,000 sets and 2 MB.

## Preview and duplicates

`POST import-api.php?action=preview` (file `file` or field `text`, optional `format`) writes nothing and
answers with one row per set: `id`, `number`, `name`, `quantity`, `status`.

- `owned`: the set is in the collection. "6080-1" and "6080" are the same set when the catalog knows
  one variant of the number; with several variants "6080-1" stays "6080-1".
- `choose`: a bare number with several variants in the catalog; add it with the + button and pick one.
- `wanted`: Brickset says it is only wanted (the wishlist, #27, uses these).
- `new`: will be downloaded.

A number that the catalog knows with one variant only is stored without it ("6080"), like the add
dialog does.

## Apply

`POST import-api.php?action=apply` with `items[]` = `<id>` or `<id>:<copies>` puts the new ones in the
download queue (docs/queue.md, origin `import`); rows that are owned, ambiguous or invalid are
skipped and counted. The copies are written to `set.txt` when the set has arrived, unless it already
has a `quantity`. Both calls need POST with `X-Studstash`, the same origin and advanced mode.

## BrickLink numbers that differ from Rebrickable's (#162)

BrickLink XML lists use BrickLink's part numbers; Rebrickable's catalog has no BrickLink column. An item
that names both, with `<REMARKS>Rebrickable part 973c01</REMARKS>` next to its `<ITEMID>`, is imported as the
Rebrickable part and teaches Studstash the pair (`part-numbers.tsv`); the part picker then finds the part by
the BrickLink number. With a Rebrickable API key in the settings, a number that matches nothing is asked at
Rebrickable in the background and the answer is kept. Without a key, or when nobody knows the number, the
picker says so in plain words.
