=== Excel Table Block ===
Contributors: codex
Tags: excel, csv, table, shortcode
Requires at least: 5.8
Tested up to: 6.5
Requires PHP: 7.0
Stable tag: 1.0.0
License: GPLv2 or later

Excel vagy CSV táblázatok importálása, admin oldali szerkesztése és shortcode-os beillesztése.

== Telepítés ==

1. Másold az `excel-table-block` mappát a WordPress `wp-content/plugins/` könyvtárába.
2. Kapcsold be a plugint a WordPress adminban.
3. Az admin menüben nyisd meg az `Excel Tables` oldalt.

== Használat ==

1. Adj nevet a táblázatnak.
2. Tölts fel `.xlsx` vagy `.csv` fájlt.
3. Import után szerkesztheted a cellákat, sorokat, oszlopokat és a színeket.
4. Másold be a kapott shortcode-ot egy Shortcode blokkba vagy Code blokkba:

`[excel_table id="123"]`

== Megjegyzések ==

Az `.xlsx` import az első munkalapot olvassa be. A CSV import vesszőt, pontosvesszőt és tabulátort is felismer.
