<?php
/**
 * Termine: school events (admins + teachers) and class dates (homework, tests, exams) that
 * everybody in a class can add. Reminders the day before come from bin/connex-jobs.php.
 */
declare(strict_types=1);

/** kind => [label, emoji, who may add it: 'class' (everyone in the class) or 'school' (teachers)] */
const EVENT_KINDS = [
    'homework'  => ['Hausaufgabe', '📝', 'class'],
    'test'      => ['Test', '🧪', 'class'],
    'exam'      => ['Schularbeit', '✍️', 'class'],
    'due'       => ['Abgabe', '📤', 'class'],
    'parents'   => ['Elternsprechtag', '👪', 'school'],
    'trip'      => ['Ausflug', '🚌', 'school'],
    'course'    => ['Lehrgang', '📚', 'school'],
    'holiday'   => ['Schulfrei', '🌴', 'school'],
    'other'     => ['Sonstiges', '📌', 'class'],
];

/** Speiseplan: meals per place. */
const MENU_MEALS = [
    'kantine' => ['mittag' => 'Mittagessen', 'veggie' => 'Vegetarisch', 'snack' => 'Jause'],
    'internat' => ['frueh' => 'Frühstück', 'mittag' => 'Mittagessen', 'abend' => 'Abendessen'],
];

/** Today's canteen lunch (for the Bereiche page), or null. */
function menu_today(): ?array
{
    return q_one("SELECT * FROM menus WHERE place = 'kantine' AND day = ? AND meal = 'mittag'", [date('Y-m-d')]);
}

/** Classes known to CONNEX (from the profiles), naturally sorted. */
function known_classes(): array
{
    $list = array_map(fn($r) => (string) $r['class_name'], q_all("SELECT DISTINCT class_name FROM users WHERE class_name != '' AND banned = 0"));
    natcasesort($list);
    return array_values($list);
}

/** May $user add or delete dates for $class ('' = whole school)? */
function can_edit_events(array $user, string $class): bool
{
    if (is_teacher($user)) {
        return true;
    }
    return $class !== '' && strcasecmp($class, (string) $user['class_name']) === 0;
}

/**
 * Dates that concern $user between $from and $to: whole-school dates + dates of their class.
 * Teachers/admins can look at any class with $class.
 */
function events_for(array $user, int $from, int $to, ?string $class = null): array
{
    $class ??= (string) $user['class_name'];
    [$cw, $cp] = course_filter('ev.course_id', $user);   // Lehrgänge: whole-school dates of the own Lehrgang
    return q_all(
        "SELECT ev.*, u.display_name, u.username, u.role,
                (SELECT 1 FROM event_done d WHERE d.event_id = ev.id AND d.user_id = ?) AS done
         FROM events ev LEFT JOIN users u ON u.id = ev.created_by
         WHERE ev.starts_at >= ? AND ev.starts_at < ? AND ((ev.class_name = '' AND $cw) OR ev.class_name = ?)
         ORDER BY ev.starts_at, ev.all_day DESC, ev.id",
        array_merge([(int) $user['id'], $from, $to], $cp, [$class])
    );
}

function event_kind(string $kind): array
{
    return EVENT_KINDS[$kind] ?? EVENT_KINDS['other'];
}

/** "Heute", "Morgen", "Übermorgen" or "Mo., 12.01.2026". */
function event_day_label(int $ts): string
{
    $days = (int) round((strtotime(date('Y-m-d', $ts)) - strtotime('today')) / 86400);
    return match ($days) {
        0 => 'Heute',
        1 => 'Morgen',
        2 => 'Übermorgen',
        default => day_label($ts),
    };
}

/** "Morgen", "Heute, 14:00 Uhr", "Mo., 12.01.2026" … */
function event_when(array $ev): string
{
    $ts = (int) $ev['starts_at'];
    return event_day_label($ts) . ((int) $ev['all_day'] ? '' : ', ' . date('H:i', $ts) . ' Uhr');
}

/** User ids an event concerns (for push): the class, or everybody for whole-school dates. */
function event_audience(array $ev): array
{
    if ($ev['class_name'] === '') {
        return course_user_ids((int) ($ev['course_id'] ?? 0));   // whole school, or one Lehrgang
    }
    return array_map(fn($r) => (int) $r['id'], q_all('SELECT id FROM users WHERE banned = 0 AND class_name = ?', [$ev['class_name']]));
}
