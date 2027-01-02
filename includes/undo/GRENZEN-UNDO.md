# Grenzen von «Undo»

Benannte Grenzen von `wp_undo` und den Undo-Punkten (Free und Pro, ab
4.22.0), aus drei Prüfungen vom 01.01.2027. Je Grenze: was die Person erlebt
und wann. Keine überschreibt still, was seither jemand geändert hat, ausser
es steht ausdrücklich da.

## Wann es keinen Punkt gibt

- Produkt, Gutschein, Begriff, Menü, Menüpunkt, Kommentar und Widget: Der
  Punkt entsteht nach dem Schreiben. Endet die Anfrage dazwischen, ist
  geändert und kein Weg zurück da (bei Beiträgen und beim Sammelstatus
  entsteht er vorher).
- Schreibt ein anderes Plugin denselben Beitrag im selben Aufruf nochmals,
  gibt es für `wp_update_post` keinen Punkt; die Antwort sagt es.
- Ist der Index länger als eine halbe Sekunde besetzt, sagen `wp_update_post`,
  `wp_bulk_update_status`, `wp_update_site_settings` und `wp_activate_theme`
  nur `undo: null`, ohne Grund.
- Scheitert das Löschen eines Widgets, nachdem es aus der Seitenleiste
  genommen ist, gibt es für diesen halben Schritt keinen Punkt.
- Suchen und Ersetzen im Namen oder in der Beschreibung eines Begriffs:
  kein Punkt. Wer es zurückhaben will, ersetzt in der Gegenrichtung oder
  trägt den alten Text wieder ein.
- Wirft ein anderes Plugin nach dem Schreiben eines Beitrags eine Ausnahme,
  nennt die Fehlerantwort den Punkt nicht. Er ist da, `wp_undo_list` zeigt
  ihn, und «Undo» fragt damit zuerst.
- Pro, Upload löschen: zuerst löschen, dann der Punkt. Ist die Platte voll,
  ist die Datei weg und `undo: null`; die Beschreibung sagt es vorher.

## Was ein Punkt nicht zurückbringt

- Ein passwortgeschützter Beitrag, den die KI auf «privat» setzt: WordPress
  löscht das Passwort, und «Undo» stellt den alten Status nicht her
  (`password_lost`), statt ihn ungeschützt zu zeigen.
- Eine gelöschte SVG-Datei: Der Punkt enthält sie, das Schreiben von SVG ist
  aber gesperrt. Ebenso eine rohe Änderung an einer Seitenbauer-Seite durch
  ein Konto ohne `unfiltered_html`.
- Der Lagerbestand eines Produkts bleibt; Liste und Antwort von `wp_undo`
  sagen es nicht nochmals. Ein geplantes Produkt, dessen Datum vorbei ist,
  wird beim «Undo» veröffentlicht, und die Antwort vermutet ein Plugin.
- Text in einer alten latin1-Datenbank, der kein gültiges UTF-8 ist, steht im
  Punkt verändert (Felder ausgenommen).
- Konto ohne `unfiltered_html`: Den Code eines Administrators im alten Text
  eines Beitrags filtert WordPress beim «Undo»; die Antwort meldet es, der
  Probelauf nicht. Bei der Beschreibung eines Begriffs sagt es der Probelauf.
- Scheitert beim «Undo» eines Titels die eine Abfrage unmittelbar vor dem
  Speichern, filtert WordPress bei einem solchen Konto auch den Inhalt, den
  das «Undo» gar nicht anfasst.
- Hatte eine Einstellung keine eigene Zeile und ihren Text nur aus dem
  Standardwert eines Plugins, steht nach dem «Undo» ein leerer Wert da.
- Ein undatierter Entwurf, den der Sammelstatus veröffentlicht, ist nach dem
  «Undo» wieder Entwurf, behält aber das Datum der Veröffentlichung.
- Pro, WPCode: Scheitert beim Aufzeichnen nur die Abfrage der Einstellungen
  oder Zuordnungen eines Snippets, hält der Punkt sie als leer, und «Undo»
  nimmt dem Snippet, was es dort hatte.
- Pro: Hat die Person die Rechte einer Datei eingeschränkt und «Undo» legt
  die Datei neu an, gelten die üblichen Rechte der Website; andere Konten auf
  demselben Server können sie dann lesen.

## Wann «Undo» zuerst fragt, ohne dass jemand etwas geändert hat

- Die Anfrage endete, bevor der Stand danach im Punkt stand, oder der Index
  war dafür besetzt: `not_compared`.
- Ein «Undo» von Feldern mit mehreren Zeilen, Preisen eines Produkts,
  Begriffen oder Kommentaren brach mitten im Schreiben ab: `changed_since`.
  Mit `force` geht es weiter.
- `wp_run_ability` auf einem Produkt hält auch Bestand und Verkaufszahl. Jede
  Bestellung danach sperrt das «Undo»; **mit `force` steht der Bestand von
  vorher da, und verkaufte Ware wird nochmals angeboten.**
- Alle Block-Widgets liegen in einer Zeile: Eine Änderung an einem anderen
  Widget sperrt; **`force` nimmt auch sie zurück.**

## Was ein erzwungenes «Undo» aufbewahrt

- Nur bei Beiträgen, Sammelstatus, Einstellungen, Optionen, Theme, Dateien
  und Snippets entsteht vorher ein Punkt (`overwritten_token`). Bei allen
  anderen Arten ist mit `force` weg, was seither geändert wurde.
- Hat jemand eine Zeile seit dem Suchen und Ersetzen gelöscht, legt `force`
  sie wieder an; dafür gibt es keinen Punkt, überschrieben wird nichts.
- Setzt das erzwungene «Undo» einen Beitrag mit Passwort auf «privat»,
  löscht WordPress das Passwort; der Punkt bringt den Status dann nicht
  zurück (`password_lost`).
- Hat die Person den Beitrag seither in den Papierkorb gelegt, bringt der
  Punkt ihn dorthin zurück, aber mit dem Status des erzwungenen «Undo» als
  früherem. Gibt ein Plugin beim Herausholen den früheren Status zurück, ist
  der Beitrag dann veröffentlicht statt Entwurf.
- Spielt eine zweite Verbindung desselben Kontos den neuen Punkt zurück,
  bevor das erzwungene «Undo» geschrieben hat, ist er verbraucht: Die Antwort
  nennt ihn noch, und das Überschriebene ist weg.
- Sind alle 50 Plätze belegt und weist die Website das erzwungene «Undo» erst
  beim Schreiben ab, ist der älteste Punkt trotzdem weg.
- Hat die Person seither einen Zugangsschlüssel in die Sammeloption eines
  Plugins eingetragen, liegt er bis zum Ablauf auch im neuen Punkt auf der
  Website; gesperrt sind nur Optionen, deren Name nach einem Schlüssel klingt.
- Von der Angabe, ob WordPress eine Option bei jedem Aufruf lädt, bleibt nur
  ja oder nein; «automatisch» kommt als ja oder nein zurück.
- Bricht die Anfrage nach dem ersten Schreiben ab, steht der Punkt in
  `wp_undo_list` («Before the undo of: …»), die Antwort nennt ihn nicht.

## Gleichzeitigkeit

- Der Stand danach wird gelesen, wenn das Speichern samt Haken fertig ist.
  Speichert in diesem Augenblick jemand anderes, zählt es zur Änderung. Bei
  Suchen und Ersetzen gilt das für die Dauer des Auftrags je Seite.
- Wer eine Seite im Editor offen hat und nach dem «Undo» speichert, bringt
  die Fassung der KI zurück; kein «Undo» fragt nach einem offenen Editor.
- Setzt ein Plugin beim «Undo» eines Titels den Alternativtext derselben
  Datei, ersetzt der nächste Schritt ihn.
- Eine Anfrage, die unter der Sperre länger als 10 Sekunden steht, verliert
  sie. Hat inzwischen eine andere geschrieben, liest sie den Index neu, bis zu
  dreimal; danach heisst es «kein Punkt», und beim Verwerfen kann die
  Punktdatei schon weg sein.
- Fragt ein Plugin aus einem Filter der Undo-Punkte deren Speicherverbrauch
  ab, während genau das geschieht, kann der Punkt der anderen Anfrage
  verschwinden, obwohl er zugesagt war.
- Läuft auf derselben Website noch eine ältere Fassung von Pro oder Free,
  kann ein Punkt verschwinden, den die KI eben zugesagt hat: Die ältere liest
  den Index weiter aus ihrem Speicher.
- Neues Free mit älterem Pro: «Undo» vergleicht nicht und überschreibt, was
  seither geändert wurde, wie vor dieser Fassung. Mit dem neuen Pro fragt es.
- Jemand schaltet einen Beitrag um, während der Sammelstatus läuft, und der
  Auftrag bricht dann ab: Diesen Beitrag bringt «Undo» nicht oder mit dem
  Status von vor dem Auftrag zurück. Endet der Auftrag, stimmt der Punkt.
- Jemand speichert dieselbe Datei oder dasselbe Snippet in einem anderen
  Editor, während «Undo» seine Testanfragen an die Website stellt: Diese
  Fassung geht verloren.
- Bricht ein «Undo» ab und setzt die Person den Beitrag danach selbst auf
  Entwurf, leert die Datei teilweise oder ändert die Einstellungen eines
  WPCode-Snippets, hält das nächste «Undo» es für seinen eigenen halben
  Schritt und schreibt ohne Frage darüber. Text und Code bleiben geschützt.

## Speicher, Anzeige, Rechte

- Grosse Aufträge des Seitenbauers: Die Grenze von 1 MB gilt je Seite, nicht
  je Punkt, und die Gesamtgrenze von 100 MB wird beim Anhängen nur gegen den
  eigenen Punkt geprüft.
- Sind alle 50 Plätze belegt und verweigert WordPress eine Änderung, ist der
  älteste Punkt trotzdem weg: Der neue entsteht vor dem Schreiben.
- Schreibt die Datenbank den Index und antwortet gleich danach nicht mehr,
  fehlt einem Punkt des Seitenbauers die Datei seines letzten Teils, und
  «Undo» verweigert ihn ganz.
- Ändert ein Plugin während des «Undo» eine Einstellung, die vorher schon
  wieder stimmte, nennt die Antwort sie trotzdem als zurückgespielt.
- Wer seither nur umstellt, ob WordPress eine Option bei jedem Aufruf lädt,
  verliert diese Umstellung beim «Undo» der Option ohne Frage.
- Ändert sich seither nur, zu welchem Eltern-Theme ein Kind-Theme gehört,
  fragt «Undo» nicht: Es vergleicht den Ordner des aktiven Themes.
- Schickt eine KI `force` als Text («yes», «on»), gilt es als Ja; «Undo»
  prüft nicht, ob sie die Person wirklich gefragt hat.
- Abgelaufene Punkte gehen mit dem nächsten neuen; verwaiste Dateien räumt in
  Free nichts auf.
- Eine Indexzeile, die kein Verzeichnis mehr ist (von aussen verändert), gilt
  als leer: Ihre Punkte sind verloren, neue entstehen wieder.
- «Alle verwerfen» zählt, was es aus den Dateien löscht, auch wenn der Index
  danach nicht geschrieben wurde.
- Beim Verwerfen und nach einem «Undo» geht die Punktdatei vor dem Eintrag:
  Verweigert die Datenbank das Schreiben, steht der Punkt noch in der Liste,
  lässt sich aber nicht mehr zurückspielen.
- Speichert ein Plugin in seinem Filter für Beschreibungen von Begriffen
  selbst etwas, geschieht das schon im Probelauf, und die Antwort sagt
  trotzdem «nichts geändert».
- Lässt sich eine Einstellung unmittelbar vor oder nach dem Schreiben nicht
  lesen, kann `wp_update_site_settings` sie als geändert melden, obwohl sie
  gleich blieb.
- Die Zusammenfassung ist nach 200 Bytes geschnitten, auch mitten in einem
  Zeichen; bei langen japanischen oder chinesischen Texten kann der Punkt
  daran scheitern, und die Seite wird nicht geschrieben.
- Die Zusammenfassung von Suchen und Ersetzen zeigt bis 40 Zeichen des
  Such- und Ersatztextes jeder Verbindung desselben Kontos.
- Wird ein Werkzeug abgeschaltet, lassen sich seine Punkte weiter
  zurückspielen; gefragt werden Recht, Umfang und der Schalter von `wp_undo`.
- Stirbt ein «Undo» von Feldern, einer Seitenbauer-Seite oder Widgets vor dem
  Leeren des Objekt-Caches, zeigt die Website den Stand der KI, bis der Cache
  abläuft oder geleert wird. Beim Produkt kann der Shop-Preis stehen bleiben,
  bis es einmal gespeichert wird.
- Lässt sich ein Gutschein beim «Undo» nicht laden, gilt er als entfernt,
  obwohl er noch gelten kann.
- Hat ein Konto kein Recht auf ungefiltertes HTML und speichert ein Plugin
  denselben Beitrag während des «Undo» nochmals, filtert WordPress dabei den
  Inhalt wie bei jedem Speichern durch dieses Konto: Ein Formular oder ein
  eingebetteter Rahmen im Text kann verschwinden.
- Ändert ein Plugin während eines erzwungenen «Undo» einen anderen Beitrag
  derselben Gruppe genau auf den Stand, den das «Undo» ihm geben wollte, so
  nimmt das Zurücknehmen dieses «Undo» auch diese Änderung zurück.
- Ein Undo-Punkt, den ein Inhalts-Werkzeug für ein Snippet von WPCode oder Woody
  angelegt hat, lässt sich nicht zurückspielen, auch mit `force` nicht: Snippets
  ändern nur die Snippet-Werkzeuge (AB_MCP_Code_Posts). Der Punkt läuft ab.
