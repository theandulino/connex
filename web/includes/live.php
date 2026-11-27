<?php
/**
 * Live updates.
 *
 * Every change in CONNEX happens through a POST request. When one finishes, its "revision"
 * marker in `live_revs` changes: scope "all" for things everyone sees (posts, likes, comments,
 * materials, …) or "u:<id>" for private things like chat messages (live_scope()).
 * Open pages ask /api/?action=pulse every few seconds; when the marker differs, they fetch
 * their own page again in the background and merge the differences into what is shown.
 */
declare(strict_types=1);

/** Limit the change marker of this request to these users (e.g. a chat message). */
function live_scope(array $userIds): void
{
    $GLOBALS['__live_scope'] = array_values(array_unique(array_map('intval', $userIds)));
}

function live_bump(string $scope): void
{
    $rev = bin2hex(random_bytes(8));
    if (q_exec('UPDATE live_revs SET rev = ? WHERE scope = ?', [$rev, $scope]) === 0) {
        try {
            q_exec('INSERT INTO live_revs (scope, rev) VALUES (?, ?)', [$scope, $rev]);
        } catch (Throwable) {
            q_exec('UPDATE live_revs SET rev = ? WHERE scope = ?', [$rev, $scope]);   // inserted meanwhile
        }
    }
}

/** Runs after every POST request (registered in bootstrap). */
function live_after_post(): void
{
    try {
        $scope = $GLOBALS['__live_scope'] ?? null;
        if ($scope === null) {
            live_bump('all');
        } else {
            foreach ($scope as $id) {
                live_bump('u:' . $id);
            }
        }
    } catch (Throwable) {
        // never break a request because of live updates
    }
}

/** The combined marker this user's pages depend on. */
function live_rev(int $userId): string
{
    try {
        $revs = array_column(q_all('SELECT scope, rev FROM live_revs WHERE scope IN (?, ?)', ['all', 'u:' . $userId]), 'rev', 'scope');
    } catch (Throwable) {
        return '';
    }
    return substr(md5(($revs['all'] ?? '') . '|' . ($revs['u:' . $userId] ?? '')), 0, 16);
}

/** Is this request the background refresh of an open page? */
function is_live_request(): bool
{
    return ($_SERVER['HTTP_X_LIVE'] ?? '') === '1';
}
