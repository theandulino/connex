# Lehrgänge

Die LBS1 unterrichtet in **4 Lehrgängen** pro Schuljahr. In CONNEX gehört jede Klasse zu einem Lehrgang. Ist die
**Trennung** eingeschaltet, sehen Schüler:innen nur Personen und Inhalte ihres eigenen Lehrgangs.
Lehrkräfte und Admins sehen alles und können wählen, für welchen Lehrgang sie etwas veröffentlichen.

## Einrichten (Administration → Lehrgänge)

1. **Termine** der 4 Lehrgänge eintragen (Beginn/Ende, laut Website der LBS1). Sie dienen der Übersicht
   („läuft gerade“, Statistik). Die Trennung gilt immer, auch außerhalb der Lehrgangszeit.
2. **Klassen zuordnen**: jede Klasse einem Lehrgang. Die Liste enthält die Klassen aus Einstellungen → Klassen,
   alle Klassen aus den Profilen und frühere Zuordnungen.
3. **„Lehrgänge voneinander trennen“** einschalten und speichern.
4. Einmal **„Bestehende Inhalte zuordnen“**: Beiträge, Brett-Einträge, Lernräume, Materialien und Schultermine,
   die Schüler:innen vor der Trennung erstellt haben, bekommen den Lehrgang ihrer jetzigen Klasse. Ohne diesen
   Schritt bleiben sie für alle sichtbar.

Klassen ohne Lehrgang zeigt die Seite als Warnung. Deren Schüler:innen sehen nur einander (und Lehrkräfte).

Wechselt jemand die Klasse, wechselt damit der Lehrgang. **Schüler:innen können im Profil nur in eine Klasse ihres eigenen
Lehrgangs wechseln** – in einen anderen Lehrgang nur über Admin → Benutzer (auch mehrere auf einmal). Wer noch keinen
Lehrgang hat, darf sich einmal eine Klasse aussuchen. Bereits veröffentlichte Inhalte behalten ihren Lehrgang.

**Ankündigung pro Lehrgang:** Administration → Einstellungen → Ankündigung hat bei eingeschalteter Trennung für jeden
Lehrgang ein eigenes Feld. Das Banner sehen nur dessen Schüler:innen (Lehrkräfte/Admins sehen alle, mit Lehrgang davor),
die Benachrichtigung geht nur an sie.

## Was getrennt ist

| Bereich | Schüler:innen sehen … |
|---|---|
| Feed | Beiträge des eigenen Lehrgangs und Beiträge „für alle“; unter Beiträgen für alle nur Kommentare von Personen, die sie sehen dürfen |
| Personen | Suche, Vorschläge, Profile, Freundschaftsanfragen: nur der eigene Lehrgang und Lehrkräfte/Admins |
| Chats | Einzelchats nur mit Freund:innen aus dem eigenen Lehrgang (Freundschaften über Lehrgänge hinweg ruhen); Klassenchat ist sowieso pro Klasse; in eigene Gruppen kann man nur Freund:innen holen |
| Schwarzes Brett, Lernhilfe | Einträge/Lernräume des eigenen Lehrgangs und solche für alle; Videocalls nur für diese |
| Lernmaterial | Material des eigenen Lehrgangs und für alle – Liste, Detail, Download und Fotos sind geschützt |
| Termine | Klassentermine wie bisher pro Klasse; Schultermine „ganze Schule“ oder für einen bestimmten Lehrgang; Erinnerungen gehen nur an Betroffene |
| Karteikarten, Arbeitsblätter, Schulbücher | sind ohnehin pro Klasse bzw. persönlich |

Lehrkräfte und Admins wählen beim Posten (Feed, Brett, Lernhilfe, Lernmaterial) **„Sichtbar für: Alle Lehrgänge / 1. … 4. Lehrgang“**
und bei Schulterminen „Ganze Schule“ oder „n. Lehrgang (ganzer Lehrgang)“. Sie sehen an Inhalten ein kleines Lehrgang-Abzeichen.

Ausschalten der Trennung zeigt sofort wieder alles allen – die Zuordnungen bleiben gespeichert.

## Technik

- Code: `web/includes/courses.php`, Admin-Seite `web/home/app/admin/lehrgaenge/`.
- Tabellen `courses` (4 Zeilen, Name + Termine) und `class_courses` (Klasse → Lehrgang), Einstellung `courses_enabled`.
- Spalte `course_id` auf `posts`, `board_items`, `help_rooms`, `materials`, `events`:
  `0` = für alle (Lehrkräfte, Admins, alte Inhalte), `-1` = Schüler:innen ohne Lehrgang, `n` = Lehrgang n.
  Gesetzt beim Erstellen mit `course_for_new()`.
- Abfragen filtern mit `course_filter('p.course_id')` (Inhalte) bzw. `course_people_filter('u')` (Personen);
  Einzelzugriffe prüfen `course_visible()` bzw. `users_meet()`. Neue Bereiche mit Inhalten für „alle“ sollten das genauso machen.
