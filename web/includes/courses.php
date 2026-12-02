<?php
/**
 * Lehrgänge: the LBS1 teaches in 4 Lehrgänge per school year. Every class belongs to one Lehrgang
 * (Admin → Lehrgänge), and when the separation is switched on, students only see people and
 * content of their own Lehrgang: feed, people/friends/chats, Schwarzes Brett, Lernhilfe,
 * Lernmaterial and school dates. Teachers and admins see everything and can address one Lehrgang
 * or all of them.
 *
 * Content gets the Lehrgang of its author when it is created (column course_id):
 *   0  = for everybody (teachers, admins, content from before the separation)
 *  -1  = students whose class has no Lehrgang (only they see it)
 *   n  = Lehrgang n
 */
declare(strict_types=1);

const COURSE_ALL = 0;
const COURSE_NONE = -1;

/** Is the separation switched on (Admin → Lehrgänge)? */
function courses_enabled(): bool
{
    return setting('courses_enabled', '0') === '1';
}

/** @return list<array{id:int, name:string, starts_on:string, ends_on:string, sort:int}> */
function courses(): array
{
    static $list = null;
    if ($list === null) {
        $list = array_map(fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'starts_on' => (string) $r['starts_on'], 'ends_on' => (string) $r['ends_on'], 'sort' => (int) $r['sort']],
            q_all('SELECT * FROM courses ORDER BY sort, id'));
    }
    return $list;
}

function course_by_id(int $id): ?array
{
    foreach (courses() as $c) {
        if ($c['id'] === $id) {
            return $c;
        }
    }
    return null;
}

function course_name(int $id): string
{
    return match (true) {
        $id === COURSE_ALL => 'Alle Lehrgänge',
        $id === COURSE_NONE => 'Ohne Lehrgang',
        default => course_by_id($id)['name'] ?? 'Lehrgang ' . $id,
    };
}

/** "08.09.2026 – 13.11.2026" or ''. */
function course_dates(array $c): string
{
    $f = fn(string $d) => $d !== '' ? date('d.m.Y', (int) strtotime($d)) : '…';
    return $c['starts_on'] === '' && $c['ends_on'] === '' ? '' : $f($c['starts_on']) . ' – ' . $f($c['ends_on']);
}

/** Is Lehrgang $c running today? */
function course_running(array $c): bool
{
    $today = date('Y-m-d');
    return $c['starts_on'] !== '' && $c['ends_on'] !== '' && $c['starts_on'] <= $today && $today <= $c['ends_on'];
}

/** class name (upper case) => course id */
function class_course_map(): array
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (q_all('SELECT class_name, course_id FROM class_courses') as $r) {
            $map[strtoupper((string) $r['class_name'])] = (int) $r['course_id'];
        }
    }
    return $map;
}

/** Lehrgang of a class, or COURSE_NONE. */
function class_course(string $class): int
{
    return class_course_map()[strtoupper(trim($class))] ?? COURSE_NONE;
}

/** Lehrgang of a person: teachers/admins COURSE_ALL, students the Lehrgang of their class (or COURSE_NONE). */
function user_course(array $user): int
{
    if (in_array($user['role'] ?? 'user', ['teacher', 'admin'], true)) {
        return COURSE_ALL;
    }
    return class_course((string) ($user['class_name'] ?? ''));
}

/** Sees this person everything (separation off, or teacher/admin)? */
function course_sees_all(?array $user = null): bool
{
    $user ??= current_user();
    return !courses_enabled() || $user === null || is_teacher($user);
}

/**
 * SQL condition for content with a course_id column: [sql, params].
 * Example: [$cw, $cp] = course_filter('p.course_id'); "… WHERE $cw", $cp
 */
function course_filter(string $column, ?array $user = null): array
{
    $user ??= current_user();
    if (course_sees_all($user)) {
        return ['1=1', []];
    }
    return ["$column IN (0, ?)", [user_course($user)]];
}

/** May $user see content of Lehrgang $courseId? */
function course_visible(int $courseId, ?array $user = null): bool
{
    $user ??= current_user();
    return course_sees_all($user) || $courseId === COURSE_ALL || $courseId === user_course($user);
}

/**
 * SQL condition for lists of people ("users" table under $alias): students see teachers/admins
 * and the students of their own Lehrgang.
 */
function course_people_filter(string $alias, ?array $viewer = null): array
{
    $viewer ??= current_user();
    if (course_sees_all($viewer)) {
        return ['1=1', []];
    }
    $mine = user_course($viewer);
    $map = class_course_map();
    if ($mine === COURSE_NONE) {
        if (!$map) {
            return ['1=1', []];   // no class has a Lehrgang yet: nobody is separated
        }
        $in = implode(',', array_fill(0, count($map), '?'));
        return ["($alias.role != 'user' OR $alias.class_name NOT IN ($in))", array_map('strval', array_keys($map))];
    }
    $classes = array_map('strval', array_keys(array_filter($map, fn($c) => $c === $mine)));
    if (!$classes) {
        return ["$alias.role != 'user'", []];
    }
    $in = implode(',', array_fill(0, count($classes), '?'));
    return ["($alias.role != 'user' OR $alias.class_name IN ($in))", $classes];
}

/**
 * May $user switch to $class themselves? With the separation on, students stay in their Lehrgang:
 * a class of another Lehrgang (or none) only through an admin. Returns an error message or null.
 */
function course_class_change_error(array $user, string $class): ?string
{
    if (!courses_enabled() || is_teacher($user) || strcasecmp($class, (string) $user['class_name']) === 0) {
        return null;
    }
    $now = user_course($user);
    if ($now === COURSE_NONE) {
        return null;   // no Lehrgang yet: the first class decides it
    }
    if (class_course($class) !== $now) {
        return 'Du kannst nur in eine Klasse deines Lehrgangs (' . course_name($now) . ') wechseln. Für einen anderen Lehrgang wende dich an die Administration.';
    }
    return null;
}

/** May these two people find each other, be friends and chat? */
function users_meet(array $a, array $b): bool
{
    if (!courses_enabled() || is_teacher($a) || is_teacher($b)) {
        return true;
    }
    return user_course($a) === user_course($b);
}

/**
 * Lehrgang for new content of $user. Teachers/admins choose (form field "course", 0 = all);
 * students always get their own Lehrgang.
 */
function course_for_new(array $user): int
{
    if (is_teacher($user)) {
        $c = (int) input('course', '0');
        return course_by_id($c) ? $c : COURSE_ALL;
    }
    return user_course($user);
}

/** "Für: [Alle Lehrgänge ▾]" select for teachers ('' for students or when the separation is off). */
function course_select_field(array $user, int $current = COURSE_ALL, string $id = 'course'): string
{
    if (!courses_enabled() || !is_teacher($user) || !courses()) {
        return '';
    }
    $h = '<div class="field"><label for="' . e($id) . '">Sichtbar für</label><select name="course" id="' . e($id) . '">'
        . '<option value="0"' . ($current === COURSE_ALL ? ' selected' : '') . '>Alle Lehrgänge</option>';
    foreach (courses() as $c) {
        $h .= '<option value="' . $c['id'] . '"' . ($current === $c['id'] ? ' selected' : '') . '>' . e($c['name']) . '</option>';
    }
    return $h . '</select></div>';
}

/** Small "2. Lehrgang" label for teachers, so they know who sees an item. */
function course_badge(int $courseId): string
{
    if (!courses_enabled() || !is_teacher() || $courseId === COURSE_ALL) {
        return '';
    }
    return '<span class="badge course-badge">' . e(course_name($courseId)) . '</span>';
}

/** Content tables with a course_id column and the column of their author. */
const COURSE_CONTENT = [
    'posts' => 'user_id',
    'board_items' => 'user_id',
    'help_rooms' => 'user_id',
    'materials' => 'user_id',
    'events' => 'created_by',
];

/**
 * Gives content of students that has no Lehrgang yet (0 or -1) the Lehrgang of its author's
 * current class. For switching the separation on with existing content. Returns changed rows.
 */
function course_backfill(): int
{
    $n = 0;
    foreach (q_all("SELECT id, role, class_name FROM users WHERE role = 'user'") as $u) {
        $course = user_course($u);
        foreach (COURSE_CONTENT as $table => $col) {
            $extra = $table === 'events' ? " AND class_name = ''" : '';
            $n += q_exec("UPDATE $table SET course_id = ? WHERE $col = ? AND course_id IN (0, -1) AND course_id != ?$extra", [$course, $u['id'], $course]);
        }
    }
    return $n;
}

/** User ids of a Lehrgang (for push to "everybody" of a Lehrgang). COURSE_ALL = everybody. */
function course_user_ids(int $courseId): array
{
    $rows = q_all("SELECT id, role, class_name FROM users WHERE banned = 0");
    return array_values(array_map(fn($r) => (int) $r['id'], array_filter($rows,
        fn($r) => $courseId === COURSE_ALL || !courses_enabled() || in_array($r['role'], ['teacher', 'admin'], true) || user_course($r) === $courseId)));
}

/* ---------- announcements per Lehrgang ---------- */

/**
 * Banners for $user: the one for everybody (setting "announcement") and the one of their Lehrgang
 * ("announcement_c<id>"). Teachers and admins see all of them, labelled. Returns [[label, text], …].
 */
function announcements_for(?array $user): array
{
    $out = [];
    if (($all = setting('announcement')) !== '') {
        $out[] = ['', $all];
    }
    if (!$user || !courses_enabled()) {
        return $out;
    }
    foreach (courses() as $c) {
        $text = setting('announcement_c' . $c['id']);
        if ($text === '') {
            continue;
        }
        if (is_teacher($user)) {
            $out[] = [$c['name'], $text];
        } elseif (user_course($user) === $c['id']) {
            $out[] = ['', $text];
        }
    }
    return $out;
}
