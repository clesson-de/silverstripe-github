# Plan: Eigene Seiten pro Repository

Stand: 2026-12-17

## Ziel

Jedes ausgewählte Repository bekommt eine echte Unterseite auf der Website. Auf ihr erscheinen die README und die Daten aus GitHub, und Redakteure können weitere Elemente hinzufügen. Die Seiten stehen im SiteTree, deshalb funktionieren Megamenü (`$Children`), Sitemap, Suche, Fluent und Berechtigungen ohne Sonderlösung.

## Entscheidungen

| Thema | Entscheidung |
|---|---|
| Seitenmodell | Echte Seiten: `GitHubRepositoryHolderPage` mit Unterseiten vom Typ `GitHubRepositoryPage` |
| Datenhaltung | Daten von GitHub bleiben auf `GitHubRepository`. Die Seite hat nur `has_one Repository` und die Inhalte aus dem CMS. |
| Sync und Seiten | Der Sync legt Seiten an und depubliziert sie, schreibt aber nie den Inhalt einer bestehenden Seite neu. |
| Neue Seiten | Entstehen als **Entwurf** (einstellbar pro Holder, Standard: Entwurf) |
| CMS-Baum | Unterseiten werden im Baum **ausgeblendet** und auf dem Holder in einem eigenen Tab per GridField verwaltet |
| Repo passt nicht mehr / gelöscht | Seite depublizieren, nicht löschen |
| Seite vom Redakteur archiviert | Wird nicht automatisch neu angelegt |
| Ein Repo, mehrere Holder | Höchstens eine Seite pro Repo. Der erste Holder, der sie anlegt, behält sie. |
| README | Wird beim Sync als HTML von GitHub geholt und gespeichert, nicht beim Seitenaufruf |
| Sprache | README bleibt Englisch (`lang="en"`), alles andere kommt über `_t()` bzw. Fluent |

## Umsetzung

### Phase 1: Daten beim Sync erweitern ✅ (2026-12-17)

> Umgesetzt: `ReadmeHTML` (als `HTMLFragment`, damit Shortcode-Beispiele in READMEs nicht ausgeführt werden), `PackageName`, `License`, `ComposerRequire`, `Helpers/ReadmeHtmlCleaner`, README-Tab im CMS. Ergebnis der Prüfung: GitHub löst relative Links **nicht** auf, und die Sprunglinks zeigen auf IDs mit Präfix `user-content-`; beides bereinigt der Cleaner. `DetailPage` und `DetailPageSuppressed` sind nach Phase 3 verschoben, weil sie die Seitenklasse brauchen. Das Modul hat bisher nur `en.yml` und `de.yml`; die übrigen vier Sprachen fehlen insgesamt.

1. **`GitHubRepository` neue Felder**
   - `ReadmeHTML` (`HTMLText`): gerenderte README
   - `PackageName` (`Varchar(200)`), `License` (`Varchar(50)`), `ComposerRequire` (`Text`, JSON): aus der `composer.json` am neuesten Tag (Fallback: Default-Branch)
   - `has_one DetailPage` → `GitHubRepositoryPage`
   - `DetailPageSuppressed` (`Boolean`): Seite wurde vom Redakteur entfernt, nicht neu anlegen. Im CMS als Checkbox, damit sie zurückgesetzt werden kann.
   - PHPDoc, `fieldLabels()`, Metadaten-Tab (read-only) ergänzen
2. **`GitHubSyncService`**
   - `fetchReadmeHtml()`: `GET /repos/{full_name}/readme?ref={tag}` mit `Accept: application/vnd.github.html`
     - erste `<h1>` entfernen
     - **Prüfen:** Löst GitHub relative Bild- und Link-URLs auf? Falls nicht, auf `raw.githubusercontent.com/{full_name}/{ref}/…` bzw. `github.com/{full_name}/blob/{ref}/…` umschreiben (eigene, getestete Methode).
     - Bei Fehlern: gespeicherten Wert behalten (wie bei den Übersetzungen)
   - `fetchComposerData()`: `composer.json` per Contents-API lesen, `name`, `license`, `require` übernehmen
   - Die beiden HEAD/GET-Abfragen für die README (`fetchHasReadme`) durch den neuen Aufruf ersetzen: Gibt es eine README, ist `HasReadme` true.

### Phase 2: Filterlogik herauslösen ✅ (2026-12-17)

> Umgesetzt als `Services/RepositoryFilter` mit fluenten Settern (`setAccountIDs`, `setLanguages`, `setName`, `setStatuses`, `setSort`, `setLimit`), dazu `availableLanguages()` und `parseList()`. Ohne Konto, Sprache oder Name wählt der Filter nichts aus; `setStatuses()` schränkt nur ein und zählt nicht als Kriterium. Das Listen-Element (und damit auch das Single-Element) nutzt die Klasse über `getRepositoryFilter()` und blendet seitdem gelöschte Repositories aus; vorher erschienen sie weiter als Kacheln. Die Holder-Seite setzt in Phase 3 ebenfalls `setStatuses([RepositoryStatus::ACTIVE])`.

3. **`Services/RepositoryFilter`** (oder `Helpers/`): nimmt Account-IDs, Programmiersprachen und Namensfilter entgegen und liefert eine `DataList`. Die bestehende Logik aus `GitHubRepositoryListElement::apply*Filter()` wandert dorthin. Das Element ruft sie nur noch auf. Bestehende Tests müssen weiter grün sein.

### Phase 3: Seitentypen ✅ (2026-12-17)

> Umgesetzt mit diesen Abweichungen:
> - Statt `has_one DetailPage` am Repository gibt es `belongs_to DetailPage` (über `GitHubRepositoryPage.Repository`). Es gibt also nur eine Verknüpfung, die nicht doppelt gepflegt werden muss. `DetailPageSuppressed` kommt in Phase 5, wo der Sync es braucht.
> - Keine Controller und keine Layout-Templates: Beide Seitentypen nutzen das `Page`-Layout der Website. Für eine Übersicht auf der Holder-Seite legt man dort ein Listen-Element an; dessen Kacheln verlinken über `$Link` auf die Repository-Seiten.
> - Redakteure können Repository-Seiten nicht selbst anlegen (`canCreate()` ist false).
> - Elemental: Die Website hat `ElementalPageExtension` schon auf `Page`. Fehlt sie, hängt `_config.php` sie an `GitHubRepositoryPage`.
> - **Website (clesson-website):** Das Theme überschreibt die Element-Templates (`GitHubRepositoryCard.ss` u. a.) und verlinkt dort noch auf `$HtmlUrl`. Das muss auf `$Link`/`$IsExternalLink` umgestellt werden, sonst führen die Kacheln weiter zu GitHub.

4. **`Pages/GitHubRepositoryHolderPage extends Page`** (wie beim Blog-Modul, damit Theme-Felder wie Menü-Einstellungen vorhanden sind)
   - Felder: `FilterName`, `FilterLanguages`, `many_many FilterAccounts`, `PublishNewPages` (`Boolean`, Standard false)
   - `$allowed_children = [GitHubRepositoryPage::class]`
   - Unterseiten im CMS-Baum ausblenden über `Hierarchy`-Konfiguration `hide_from_cms_tree` (ausblenden nur im CMS-Baum, `$Children` im Frontend bleibt erhalten). **Prüfen**, dass Megamenü und Sitemap die Seiten weiter sehen.
   - Tab „Repositories“ mit GridField der Unterseiten → `Forms/GridFieldConfig_RepositoryPagesInHolder`
     - Spalten: Titel, Repository, Status (Entwurf/veröffentlicht/geändert), letzte Synchronisation
     - Bearbeiten-Button führt in den normalen Seiten-Editor (`admin/pages/edit/show/{ID}`) → eigene Komponente `GridFieldAction_EditPage`; kein Hinzufügen-Button (Seiten entstehen durch den Sync)
     - Kein Löschen im GridField, archiviert wird im Seiten-Editor
   - Hinweis im CMS, wenn keine Filter gesetzt sind (dann werden keine Seiten angelegt)
   - Controller `GitHubRepositoryHolderPageController`: Übersicht der veröffentlichten Unterseiten (Kacheln, Include wie im Listen-Element wiederverwenden)
5. **`Pages/GitHubRepositoryPage extends Page`**
   - `has_one Repository` → `GitHubRepository`, Elemental über `ElementalPageExtension`
   - `$can_be_root = false`, `$allowed_children = []`, `$show_in_sitetree` / Hinzufügen nur unter Holder
   - Read-only-Hinweis im CMS: welches Repository, letzter Sync, Link zu GitHub
   - Fallback-Werte für SEO: `MetaDescription` leer → `Repository.Description`
   - Template `Layout/GitHubRepositoryPage.ss`: rendert `$ElementalArea`, sonst nichts Festes
6. **`GitHubRepository::Link()`**: veröffentlichte Detailseite → `DetailPage()->Link()`, sonst `HtmlUrl`. Dazu `getIsExternalLink()`, damit das Template `target="_blank"` nur bei GitHub-Links setzt. Listen- und Single-Element-Template auf `$Link` umstellen.

### Phase 4: Elemente für die Repo-Seite ✅ (2026-12-17)

> Umgesetzt mit diesen Erkenntnissen:
> - Gemeinsames Verhalten steckt in `Traits/RepositoryPageElementTrait`, nicht in einer abstrakten Basisklasse: Elemental erzeugt für jede Unterklasse von `BaseElement` ein `singleton()`, das bei abstrakten Klassen scheitert.
> - `Extensions/RepositoryElementsExtension` (an `SiteTree`) entfernt beide Elemente aus der Auswahl aller anderen Seitentypen.
> - **Wichtig für Phase 5:** Elemental legt den Inhaltsbereich einer Seite nur an, wenn im Entwurfsmodus (`Versioned::DRAFT`) geschrieben wird. `addDefaultElements()` wechselt deshalb selbst in den Entwurfsmodus; der Sync-Task muss Seiten ebenfalls im Entwurfsmodus anlegen.
> - ~~Die Elemental-Registrierung für `GitHubRepositoryPage` steht jetzt in `_config/extensions.yml`.~~ In Phase 5 zurückgenommen, siehe dort.
> - Beide Seitentypen nutzen in `getCMSFields()` jetzt den Standard-Stil ohne `beforeUpdateCMSFields()`.
> - Die Elemente erben die Rechte der Seite; nur die Listen-Elemente bleiben Administratoren vorbehalten.

7. **`Elements/GitHubRepositoryReadmeElement`**: zeigt `ReadmeHTML` des Repositories der aktuellen Seite (in `<div lang="en">`). Liegt das Element nicht auf einer `GitHubRepositoryPage`, rendert es nichts.
8. **`Elements/GitHubRepositoryHeaderElement`**: Name/Promotion-Titel, Beschreibung, neueste Version, `composer require {PackageName}`, Anforderungen, Lizenz, Sterne, Forks, Übersetzungen, Link zu GitHub.
9. Konfiguration `GitHubRepositoryPage::$default_elements = [Header, Readme]`. Der Sync legt diese Elemente nur beim Anlegen der Seite an.

### Phase 5: Seiten-Sync ✅ (2026-12-17)

> Umgesetzt als `Services/GitHubRepositoryPageSyncService`, aufgerufen am Ende von `GitHubSyncService::run()`; Fehler landen im Sync-Log, ohne den übrigen Sync abzubrechen. Erkenntnisse:
> - **Korrektur zu Phase 4:** Die Elemental-Registrierung in `extensions.yml` war nicht harmlos. Silverstripe legt die Extension-Instanz zwar nur einmal an, aber das `has_one` der Extension landet zusätzlich in der Tabelle der Unterklasse. `GitHub_RepositoryPage` bekam so eine eigene Spalte `ElementalAreaID`, die Fluent nicht lokalisiert; alle Sprachen teilten sich einen Inhaltsbereich. Die Registrierung steht deshalb wieder bedingt in `_config.php` (mit Begründung im Kommentar), ein Test sichert das ab.
> - Fluent: Neue Seiten entstehen in der Standardsprache mit den Standard-Elementen; das Speichern in jeder weiteren Sprache lokalisiert die Seite, und Fluent kopiert dabei den Inhaltsbereich (`localised_copy` der Website). Veröffentlicht wird jede Sprache direkt nach ihrer Lokalisierung. Ein eigener Test mit zwei Locales deckt das ab.
> - `DetailPageSuppressed` wird von `GitHubRepositoryPage::onAfterArchive()` gesetzt und ist im Repository-Formular als Checkbox änderbar. Folge: Wird eine Holder-Seite archiviert, gelten auch ihre Repositories als unterdrückt (im README beschrieben).
> - Seiten werden auch gefunden, wenn sie nur noch live existieren (aus dem Entwurf entfernt), damit keine zweite Seite entsteht.

10. **`Services/GitHubRepositoryPageSyncService`**, aufgerufen am Ende von `GitHubSyncService::run()` (eigene Klasse, eigener Log-Abschnitt):
    - Für jede Holder-Seite (sortiert nach `Sort`, `ID`): passende Repositories über `RepositoryFilter`, Status aktiv
    - Repo ohne Detailseite und nicht `DetailPageSuppressed` → Seite anlegen
      - Titel und URLSegment aus `Name`, Elterseite = Holder, Standard-Elemente anlegen
      - `write()` (Entwurf); bei `PublishNewPages` zusätzlich `publishRecursive()`
      - Mit Fluent: Seite in jeder Locale lokalisieren (`FluentState::withState()`); nur wenn Fluent installiert ist
    - `DetailPageID` gesetzt, Seite existiert aber in keiner Stage mehr → `DetailPageSuppressed = true`, `DetailPageID = 0`
    - Repo hat Seite, passt aber zu keinem Holder mehr oder Status `deleted` → `doUnpublish()`
    - Repo passt zu einem zweiten Holder → überspringen, Hinweis im Log
    - Läuft als CLI-Task ohne angemeldetes Mitglied: Schreibzugriffe ohne `can*()`-Prüfung, das ist hier gewollt
11. **`GitHubRepositoryPage::onAfterArchive`** (oder `onBeforeDelete` in Live+Draft): `DetailPageSuppressed` am Repository setzen. Das macht den Fall aus Punkt 10 robuster, die Prüfung im Sync bleibt als Absicherung.

### Phase 6: Abschluss

> Stand 2026-12-17: Tests (60, mit Datenbank und Fluent) und README sind mit jeder Phase mitgewachsen. Neu: `fr.yml`, `it.yml`, `nl.yml`, `es.yml` für das ganze Modul (fehlten schon vor diesem Plan) und `TranslationFilesTest`, der wie in den anderen Modulen gleiche Keys in gleicher Reihenfolge und gleiche Platzhalter prüft. Version: **1.3.0** (neue Funktionen und DB-Felder, keine Breaking Changes; `$HtmlUrl` bleibt erhalten). Offen: Prüfung im CMS im Browser; Tag und GitHub-Release; in clesson-website Modul aktualisieren und die Theme-Templates von `$HtmlUrl` auf `$Link` umstellen.

12. Übersetzungen: alle neuen Keys in allen sechs Sprachdateien (en, de, fr, it, nl, es), Sie-Form im Deutschen
13. Tests
    - `RepositoryFilter`: gleiche Ergebnisse wie bisher das Element
    - README-Aufbereitung: `<h1>` entfernen, relative URLs umschreiben
    - Composer-Daten parsen
    - Seiten-Sync: anlegen als Entwurf, anlegen und veröffentlichen, nicht erneut anlegen nach Archivieren, depublizieren bei nicht mehr passendem Repo, CMS-Inhalt bleibt bei erneutem Sync unverändert, kein zweiter Holder
    - `GitHubRepository::Link()` mit und ohne veröffentlichte Seite
14. README des Moduls: Abschnitt „Repository pages“ (Holder anlegen, Filter, Entwurf/Veröffentlichen, Megamenü über `$Children`, Template-Overrides)
15. Neue Minor-Version (neue Funktion, keine Breaking Changes)

## Offene Punkte

- Verhalten von `hide_from_cms_tree` in SS6 und mit Fluent im Megamenü praktisch prüfen.
- Auflösung relativer URLs im HTML von GitHub prüfen (siehe Punkt 2).
- Ob die README-Elemente auch auf anderen Seiten mit Auswahl eines Repositories nutzbar sein sollen, z. B. als Ersatz für `GitHubRepositorySingleElement`: vorerst nein.
- Release Notes (`/releases`) als eigenes Element: spätere Ausbaustufe.
