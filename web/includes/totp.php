<?php
/**
 * Two-factor login (TOTP, RFC 6238 — works with Google Authenticator, Microsoft Authenticator, Aegis, 1Password …).
 * The secret is stored encrypted (key from data/live.key), so a database dump alone does not reveal it.
 * Recovery codes are stored as hashes and work once each.
 */

const TOTP_DIGITS = 6;
const TOTP_PERIOD = 30;
const TOTP_RECOVERY_CODES = 8;

function base32_encode(string $bin): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($bin) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        $out .= $alphabet[bindec(str_pad($chunk, 5, '0'))];
    }
    return $out;
}

function base32_decode(string $b32): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $b32))) as $c) {
        $bits .= str_pad(decbin(strpos($alphabet, $c)), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $out .= chr(bindec($byte));
        }
    }
    return $out;
}

function totp_new_secret(): string
{
    return base32_encode(random_bytes(20));   // 160 bit, 32 characters
}

function totp_code(string $secretB32, int $step): string
{
    $h = hash_hmac('sha1', pack('J', $step), base32_decode($secretB32), true);
    $o = ord($h[19]) & 0x0f;
    $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string) ($n % (10 ** TOTP_DIGITS)), TOTP_DIGITS, '0', STR_PAD_LEFT);
}

/** The time step the code belongs to (±1 step for clock drift), or null. $last: last used step (no replay). */
function totp_check(string $secretB32, string $code, ?int $last = null): ?int
{
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== TOTP_DIGITS) {
        return null;
    }
    $now = intdiv(time(), TOTP_PERIOD);
    foreach ([0, -1, 1] as $d) {
        $step = $now + $d;
        if (($last === null || $step > $last) && hash_equals(totp_code($secretB32, $step), $code)) {
            return $step;
        }
    }
    return null;
}

function totp_key(): string
{
    return hash_hmac('sha256', 'connex-totp', live_secret(), true);
}

function totp_seal(string $secret): string
{
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return base64_encode($nonce . sodium_crypto_secretbox($secret, $nonce, totp_key()));
}

function totp_open(?string $sealed): ?string
{
    $raw = base64_decode((string) $sealed, true);
    if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
        return null;
    }
    $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), totp_key());
    return $plain === false ? null : $plain;
}

function totp_enabled(array $user): bool
{
    return !empty($user['totp_secret']);
}

function totp_uri(array $user, string $secretB32): string
{
    $issuer = 'CONNEX';
    return 'otpauth://totp/' . rawurlencode($issuer . ':' . $user['username']) . '?secret=' . $secretB32 . '&issuer=' . $issuer;
}

/** New recovery codes: returns [plain codes to show once, JSON of their hashes to store]. */
function totp_recovery_new(): array
{
    $codes = [];
    for ($i = 0; $i < TOTP_RECOVERY_CODES; $i++) {
        $c = strtolower(base32_encode(random_bytes(5)));   // 8 characters, 40 bit
        $codes[] = substr($c, 0, 4) . '-' . substr($c, 4, 4);
    }
    return [$codes, json_encode(array_map(fn($c) => hash('sha256', str_replace('-', '', $c)), $codes))];
}

/** Uses a recovery code: true and removes it, or false. */
function totp_use_recovery(array $user, string $code): bool
{
    $hashes = json_decode((string) ($user['totp_recovery'] ?? ''), true) ?: [];
    $h = hash('sha256', strtolower(preg_replace('/[^A-Za-z2-7]/', '', $code)));
    foreach ($hashes as $i => $stored) {
        if (hash_equals($stored, $h)) {
            unset($hashes[$i]);
            q_exec('UPDATE users SET totp_recovery = ? WHERE id = ?', [json_encode(array_values($hashes)), $user['id']]);
            return true;
        }
    }
    return false;
}

function totp_recovery_left(array $user): int
{
    return count(json_decode((string) ($user['totp_recovery'] ?? ''), true) ?: []);
}

/* ---------- QR code (byte mode, versions 1–6) as SVG, for the authenticator app ---------- */

function qr_svg(string $text, int $module = 6): string
{
    $m = qr_matrix($text);
    $n = count($m);
    $size = ($n + 8) * $module;
    $path = '';
    for ($y = 0; $y < $n; $y++) {
        for ($x = 0; $x < $n; $x++) {
            if ($m[$y][$x]) {
                $s = $x;
                while ($x < $n && $m[$y][$x]) {
                    $x++;
                }
                $path .= 'M' . (($s + 4) * $module) . ' ' . (($y + 4) * $module) . 'h' . (($x - $s) * $module) . 'v' . $module . 'h-' . (($x - $s) * $module) . 'z';
            }
        }
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $size . ' ' . $size . '" width="' . $size . '" height="' . $size . '" role="img" aria-label="QR-Code für die Authenticator-App">'
        . '<rect width="' . $size . '" height="' . $size . '" fill="#fff"/><path d="' . $path . '" fill="#000"/></svg>';
}

/** @return list<list<bool>> */
function qr_matrix(string $text): array
{
    // [ecl index, format bits]: M first (good balance), then L if the text is too long for M
    $levels = [[1, 0], [0, 1]];
    $eccPerBlock = [[-1, 7, 10, 15, 20, 26, 18], [-1, 10, 16, 26, 18, 24, 16]];
    $numBlocks = [[-1, 1, 1, 1, 1, 1, 2], [-1, 1, 1, 1, 2, 2, 4]];
    $raw = function (int $v): int {
        $r = (16 * $v + 128) * $v + 64;
        if ($v >= 2) {
            $na = intdiv($v, 7) + 2;
            $r -= (25 * $na - 10) * $na - 55;
        }
        return $r;
    };
    $data = array_values(unpack('C*', $text) ?: []);
    $ver = 0;
    foreach ($levels as [$e, $fb]) {
        for ($v = 1; $v <= 6; $v++) {
            $cap = (intdiv($raw($v), 8) - $eccPerBlock[$e][$v] * $numBlocks[$e][$v]) * 8;
            if (4 + 8 + count($data) * 8 <= $cap) {
                $ver = $v;
                break 2;
            }
        }
    }
    if (!$ver) {
        throw new RuntimeException('Text zu lang für den QR-Code.');
    }

    // data bits → codewords
    $bits = [];
    $app = function (int $val, int $n) use (&$bits) {
        for ($i = $n - 1; $i >= 0; $i--) {
            $bits[] = ($val >> $i) & 1;
        }
    };
    $app(4, 4);
    $app(count($data), 8);
    foreach ($data as $b) {
        $app($b, 8);
    }
    $app(0, min(4, $cap - count($bits)));
    $app(0, (8 - count($bits) % 8) % 8);
    for ($pad = 0xEC; count($bits) < $cap; $pad ^= 0xEC ^ 0x11) {
        $app($pad, 8);
    }
    $cw = [];
    foreach (array_chunk($bits, 8) as $byte) {
        $cw[] = bindec(implode('', $byte));
    }

    // Reed-Solomon
    $gfMul = function (int $x, int $y): int {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z & 0xFF;
    };
    $ecl = $eccPerBlock[$e][$ver];
    $div = array_merge(array_fill(0, $ecl - 1, 0), [1]);
    $root = 1;
    for ($i = 0; $i < $ecl; $i++) {
        for ($j = 0; $j < $ecl; $j++) {
            $div[$j] = $gfMul($div[$j], $root);
            if ($j + 1 < $ecl) {
                $div[$j] ^= $div[$j + 1];
            }
        }
        $root = $gfMul($root, 2);
    }
    $nb = $numBlocks[$e][$ver];
    $rawCw = intdiv($raw($ver), 8);
    $nShort = $nb - $rawCw % $nb;
    $shortLen = intdiv($rawCw, $nb);
    $blocks = [];
    $k = 0;
    for ($i = 0; $i < $nb; $i++) {
        $dat = array_slice($cw, $k, $shortLen - $ecl + ($i < $nShort ? 0 : 1));
        $k += count($dat);
        $rem = array_fill(0, $ecl, 0);
        foreach ($dat as $b) {
            $f = $b ^ array_shift($rem);
            $rem[] = 0;
            foreach ($div as $ii => $c) {
                $rem[$ii] ^= $gfMul($c, $f);
            }
        }
        if ($i < $nShort) {
            $dat[] = 0;
        }
        $blocks[] = array_merge($dat, $rem);
    }
    $all = [];
    for ($i = 0; $i < count($blocks[0]); $i++) {
        foreach ($blocks as $j => $blk) {
            if ($i !== $shortLen - $ecl || $j >= $nShort) {
                $all[] = $blk[$i];
            }
        }
    }

    // modules
    $n = $ver * 4 + 17;
    $mod = array_fill(0, $n, array_fill(0, $n, false));
    $fn = array_fill(0, $n, array_fill(0, $n, false));
    $set = function (int $x, int $y, bool $d) use (&$mod, &$fn) {
        $mod[$y][$x] = $d;
        $fn[$y][$x] = true;
    };
    for ($i = 0; $i < $n; $i++) {
        $set(6, $i, $i % 2 === 0);
        $set($i, 6, $i % 2 === 0);
    }
    foreach ([[3, 3], [$n - 4, 3], [3, $n - 4]] as [$cx, $cy]) {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $xx = $cx + $dx;
                $yy = $cy + $dy;
                if ($xx >= 0 && $xx < $n && $yy >= 0 && $yy < $n) {
                    $d = max(abs($dx), abs($dy));
                    $set($xx, $yy, $d !== 2 && $d !== 4);
                }
            }
        }
    }
    if ($ver > 1) {   // one alignment pattern for versions 2–6
        $p = $ver * 4 + 10;
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $set($p + $dx, $p + $dy, max(abs($dx), abs($dy)) !== 1);
            }
        }
    }
    $format = function (int $mask) use ($fb, $n, $set) {
        $data = $fb << 3 | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = ($data << 10 | $rem) ^ 0x5412;
        $b = fn(int $i) => (($bits >> $i) & 1) !== 0;
        for ($i = 0; $i < 6; $i++) {
            $set(8, $i, $b($i));
        }
        $set(8, 7, $b(6));
        $set(8, 8, $b(7));
        $set(7, 8, $b(8));
        for ($i = 9; $i < 15; $i++) {
            $set(14 - $i, 8, $b($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $set($n - 1 - $i, 8, $b($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $set(8, $n - 15 + $i, $b($i));
        }
        $set(8, $n - 8, true);
    };
    $format(0);
    $i = 0;
    $total = count($all) * 8;
    for ($right = $n - 1; $right >= 1; $right -= 2) {
        if ($right === 6) {
            $right = 5;
        }
        for ($vert = 0; $vert < $n; $vert++) {
            for ($j = 0; $j < 2; $j++) {
                $x = $right - $j;
                $y = (($right + 1) & 2) === 0 ? $n - 1 - $vert : $vert;
                if (!$fn[$y][$x] && $i < $total) {
                    $mod[$y][$x] = (($all[$i >> 3] >> (7 - ($i & 7))) & 1) !== 0;
                    $i++;
                }
            }
        }
    }
    $masks = [
        fn($x, $y) => ($x + $y) % 2 === 0, fn($x, $y) => $y % 2 === 0, fn($x, $y) => $x % 3 === 0,
        fn($x, $y) => ($x + $y) % 3 === 0, fn($x, $y) => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
        fn($x, $y) => $x * $y % 2 + $x * $y % 3 === 0, fn($x, $y) => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
        fn($x, $y) => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
    ];
    $apply = function (int $m) use (&$mod, $fn, $n, $masks) {
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                if (!$fn[$y][$x] && $masks[$m]($x, $y)) {
                    $mod[$y][$x] = !$mod[$y][$x];
                }
            }
        }
    };
    $penalty = function () use (&$mod, $n): int {
        $res = 0;
        $runs = function (array $line) use (&$res, $n) {
            $color = false;
            $len = 0;
            $hist = array_fill(0, 7, 0);
            $add = function (int $l) use (&$hist, $n) {
                if ($hist[0] === 0) {
                    $l += $n;
                }
                array_pop($hist);
                array_unshift($hist, $l);
            };
            $count = function () use (&$hist): int {
                $k = $hist[1];
                $core = $k > 0 && $hist[2] === $k && $hist[3] === $k * 3 && $hist[4] === $k && $hist[5] === $k;
                return ($core && $hist[0] >= $k * 4 && $hist[6] >= $k ? 1 : 0) + ($core && $hist[6] >= $k * 4 && $hist[0] >= $k ? 1 : 0);
            };
            foreach ($line as $c) {
                if ($c === $color) {
                    $len++;
                    if ($len === 5) {
                        $res += 3;
                    } elseif ($len > 5) {
                        $res++;
                    }
                } else {
                    $add($len);
                    if (!$color) {
                        $res += $count() * 40;
                    }
                    $color = $c;
                    $len = 1;
                }
            }
            if ($color) {
                $add($len);
                $len = 0;
            }
            $add($len + $n);
            $res += $count() * 40;
        };
        for ($y = 0; $y < $n; $y++) {
            $runs($mod[$y]);
        }
        for ($x = 0; $x < $n; $x++) {
            $runs(array_column($mod, $x));
        }
        for ($y = 0; $y < $n - 1; $y++) {
            for ($x = 0; $x < $n - 1; $x++) {
                $c = $mod[$y][$x];
                if ($c === $mod[$y][$x + 1] && $c === $mod[$y + 1][$x] && $c === $mod[$y + 1][$x + 1]) {
                    $res += 3;
                }
            }
        }
        $dark = 0;
        foreach ($mod as $row) {
            $dark += count(array_filter($row));
        }
        $total = $n * $n;
        return $res + (intdiv(abs($dark * 20 - $total * 10) + $total - 1, $total) - 1) * 10;
    };
    $best = 0;
    $bestP = null;
    for ($m = 0; $m < 8; $m++) {
        $apply($m);
        $format($m);
        $p = $penalty();
        if ($bestP === null || $p < $bestP) {
            $best = $m;
            $bestP = $p;
        }
        $apply($m);
    }
    $apply($best);
    $format($best);
    return $mod;
}
