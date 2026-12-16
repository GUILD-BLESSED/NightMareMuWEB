<?php
/**
 * Motor Hexadecimal de Ítems (16 bytes / 32 HEX) y Colocador de Inventario Principal (Slots 12..75)
 * Compatible con SilentDevs Season 6 Episodio 3 / SQL Server 2019
 */

declare(strict_types=1);

/**
 * Calcula el precio total según configuración del ítem en WEB_SHOP_ITEMS y opciones elegidas.
 */
function calculateWebShopItemPrice(array $itemRow, array $opts): array
{
    $basePrice = max(0, (int)($itemRow['base_price'] ?? 0));
    $maxLvl    = max(0, min(15, (int)($itemRow['max_level'] ?? 15)));
    $lvlCost   = max(0, (int)($itemRow['price_per_level'] ?? 0));

    $maxOpt    = max(0, min(7, (int)($itemRow['max_option'] ?? 7)));
    $optCost   = max(0, (int)($itemRow['price_per_option'] ?? 0));

    $allowLuck = ((int)($itemRow['allow_luck'] ?? 0) === 1);
    $luckCost  = max(0, (int)($itemRow['price_luck'] ?? 0));

    $allowSkill = ((int)($itemRow['allow_skill'] ?? 0) === 1) && ((int)($itemRow['has_skill_avail'] ?? 0) === 1);
    $skillCost  = max(0, (int)($itemRow['price_skill'] ?? 0));

    $maxExc     = max(0, min(6, (int)($itemRow['max_exc_opts'] ?? 0)));
    $excCost    = max(0, (int)($itemRow['price_per_exc'] ?? 0));

    $allowAnc   = ((int)($itemRow['allow_ancient'] ?? 0) === 1);
    $ancCost    = max(0, (int)($itemRow['price_ancient'] ?? 0));

    $allowHarm  = ((int)($itemRow['allow_harmony'] ?? 0) === 1);
    $harmCost   = max(0, (int)($itemRow['price_harmony'] ?? 0));

    $allow380   = ((int)($itemRow['allow_opt380'] ?? 0) === 1) && ((int)($itemRow['is_380_avail'] ?? 0) === 1);
    $opt380Cost = max(0, (int)($itemRow['price_opt380'] ?? 0));

    $maxSock    = max(0, min(5, (int)($itemRow['max_sockets'] ?? 0)));
    $sockCost   = max(0, (int)($itemRow['price_per_socket'] ?? 0));

    $level = max(0, min($maxLvl, (int)($opts['level'] ?? 0)));
    $opt   = max(0, min($maxOpt, (int)($opts['option'] ?? 0)));
    $luck  = ($allowLuck && !empty($opts['luck'])) ? 1 : 0;
    $skill = ($allowSkill && !empty($opts['skill'])) ? 1 : 0;

    $excFlags = is_array($opts['exc'] ?? null) ? $opts['exc'] : [];
    $cleanExc = [];
    foreach ($excFlags as $f) {
        $bit = (int)$f;
        if ($bit >= 1 && $bit <= 6 && !in_array($bit, $cleanExc, true)) {
            $cleanExc[] = $bit;
        }
        if (count($cleanExc) >= $maxExc) {
            break;
        }
    }

    $ancient = ($allowAnc && !empty($opts['ancient'])) ? (int)$opts['ancient'] : 0;
    if (!in_array($ancient, [0, 5, 6], true)) {
        $ancient = 0;
    }

    $harmony = ($allowHarm && !empty($opts['harmony'])) ? 1 : 0;
    $opt380  = ($allow380 && !empty($opts['opt380'])) ? 1 : 0;
    $sockets = max(0, min($maxSock, (int)($opts['sockets'] ?? 0)));

    $total = $basePrice
        + ($level * $lvlCost)
        + ($opt * $optCost)
        + ($luck * $luckCost)
        + ($skill * $skillCost)
        + (count($cleanExc) * $excCost)
        + ($ancient > 0 ? $ancCost : 0)
        + ($harmony * $harmCost)
        + ($opt380 * $opt380Cost)
        + ($sockets * $sockCost);

    return [
        'total_price' => $total,
        'normalized'  => [
            'level'   => $level,
            'option'  => $opt,
            'luck'    => $luck,
            'skill'   => $skill,
            'exc'     => $cleanExc,
            'ancient' => $ancient,
            'harmony' => $harmony,
            'opt380'  => $opt380,
            'sockets' => $sockets,
        ],
    ];
}

/**
 * Construye los 16 bytes (32 caracteres HEX) estándar de Season 6 Episodio 3.
 * Byte 0: ItemIndex (0..255)
 * Byte 1: Level (bits 3..6 -> level*8), Skill (bit 7 -> 128), Luck (bit 2 -> 4), Option low 2 bits (bits 0..1)
 * Byte 2: Durability (0..255)
 * Bytes 3..6: Serial (4 bytes big-endian hex)
 * Byte 7: ItemSection low 4 bits (bits 4..7 -> sec*16), Option bit 2 (bit 6 -> +64), Exc bits 0..5 (bits 0..5)
 * Byte 8: Ancient (0, 5, 6)
 * Byte 9: ItemSection high bit (bit 7 -> +128 if sec >= 16) + ItemIndex high bit (bit 3 -> +8 if idx >= 256) + Option380 (bit 2 -> +4)
 * Byte 10: Harmony / Jewel of Harmony option
 * Bytes 11..15: 5 Sockets (FF = socket vacío/abierto, FE = deshabilitado/sin socket)
 */
function buildItemHex16(array $itemRow, array $normOpts, int $serialInt): string
{
    $sec = (int)$itemRow['item_sec'];
    $idx = (int)$itemRow['item_idx'];
    $dur = max(1, min(255, (int)($itemRow['base_dur'] ?? 1)));

    $level   = (int)$normOpts['level'];
    $option  = (int)$normOpts['option'];
    $luck    = (int)$normOpts['luck'];
    $skill   = (int)$normOpts['skill'];
    $excList = $normOpts['exc'];
    $ancient = (int)$normOpts['ancient'];
    $harmony = (int)$normOpts['harmony'];
    $opt380  = (int)$normOpts['opt380'];
    $sockets = (int)$normOpts['sockets'];

    // Byte 0: idx mod 256
    $b0 = $idx & 0xFF;

    // Byte 1: skill(128) + level*8 + luck*4 + (option & 3)
    $b1 = (($skill ? 1 : 0) << 7)
        | (($level & 0x0F) << 3)
        | (($luck ? 1 : 0) << 2)
        | ($option & 0x03);

    // Byte 2: dur
    $b2 = $dur & 0xFF;

    // Bytes 3..6: 4-byte serial
    $serialHex = strtoupper(str_pad(dechex($serialInt & 0xFFFFFFFF), 8, '0', STR_PAD_LEFT));

    // Byte 7: (sec & 0x0F) << 4 | ((option >= 4) ? 0x40 : 0) | exc_bits (0..63)
    $excMask = 0;
    foreach ($excList as $bitNum) {
        if ($bitNum >= 1 && $bitNum <= 6) {
            $excMask |= (1 << ($bitNum - 1));
        }
    }
    $b7 = ((($sec & 0x0F) << 4) | (($option >= 4) ? 0x40 : 0) | ($excMask & 0x3F)) & 0xFF;

    // Byte 8: Ancient (0, 5, 6)
    $b8 = $ancient & 0xFF;

    // Byte 9: sec >= 16 -> 0x80; opt380 -> 0x04; idx >= 256 -> 0x08
    $b9 = 0;
    if ($sec >= 16) $b9 |= 0x80;
    if ($idx >= 256) $b9 |= 0x08;
    if ($opt380) $b9 |= 0x04;

    // Byte 10: Harmony (0x10 básico si activo)
    $b10 = $harmony ? 0x10 : 0x00;

    // Bytes 11..15: Sockets (FF = socket vacío disponible, FE = sin socket)
    $sockBytes = [];
    for ($s = 0; $s < 5; $s++) {
        $sockBytes[] = ($s < $sockets) ? 'FF' : 'FE';
    }

    $prefix = sprintf('%02X%02X%02X', $b0, $b1, $b2);
    $mid    = sprintf('%02X%02X%02X%02X', $b7, $b8, $b9, $b10);
    return strtoupper($prefix . $serialHex . $mid . implode('', $sockBytes));
}

/**
 * Obtiene serial único desde procedimiento SQL o fallback seguro.
 */
function getNextWebShopSerial(PDO $pdo): int
{
    try {
        $stmt = $pdo->query("EXEC [dbo].[sp_WebShop_NextSerial]");
        $val = $stmt->fetchColumn();
        if ($val !== false && is_numeric($val)) {
            return (int)$val;
        }
    } catch (Throwable $e) {
        // Fallback si el SP aún no fue creado
    }
    return random_int(10000000, 2147483640);
}

/**
 * Busca espacio libre en el inventario principal (slots 12..75 -> matriz 8x8) para un ítem de tamaño X x Y.
 * Retorna ['slot' => int, 'hex' => string] o null si no cabe.
 */
function placeItemInMainInventory(string $invHex, int $itemW, int $itemH, string $newItemHex16): ?array
{
    $slotBytes = 16; // Season 6 Ep 3 estándar: 16 bytes = 32 hex chars por slot
    $totalSlots = intdiv(strlen($invHex), $slotBytes * 2);
    if ($totalSlots < 76) {
        return null;
    }

    // Marcar celdas ocupadas en la matriz 8x8 del inventario principal (slots 12..75)
    $occupied = array_fill(0, 8, array_fill(0, 8, false));

    // Primero marcar slots ocupados por ítems existentes en 12..75
    for ($s = 12; $s <= 75; $s++) {
        $chunk = substr($invHex, $s * 32, 32);
        if (strlen($chunk) < 32) continue;
        $b0 = hexdec(substr($chunk, 0, 2));
        $b7 = hexdec(substr($chunk, 14, 2));
        $b9 = hexdec(substr($chunk, 18, 2));
        $sec = (($b7 >> 4) & 0x0F) + (($b9 & 0x80) ? 16 : 0);
        $idx = $b0 + (($b9 & 0x08) ? 256 : 0);

        // En MuOnline, un slot con byte0=FF y byte7=FF y byte9=FF está vacío
        $isEmpty = (strtoupper($chunk) === str_repeat('F', 32))
            || (strtoupper(substr($chunk, 0, 4)) === 'FFFF' && strtoupper(substr($chunk, 14, 2)) === 'FF');

        if (!$isEmpty) {
            $rel = $s - 12;
            $r = intdiv($rel, 8);
            $c = $rel % 8;
            $occupied[$r][$c] = true;
        }
    }

    $w = max(1, min(8, $itemW));
    $h = max(1, min(8, $itemH));

    for ($r = 0; $r <= 8 - $h; $r++) {
        for ($c = 0; $c <= 8 - $w; $c++) {
            $fits = true;
            for ($dy = 0; $dy < $h; $dy++) {
                for ($dx = 0; $dx < $w; $dx++) {
                    if ($occupied[$r + $dy][$c + $dx]) {
                        $fits = false;
                        break 2;
                    }
                }
            }
            if ($fits) {
                $targetSlot = 12 + ($r * 8) + $c;
                $offset = $targetSlot * 32;
                $updatedHex = substr($invHex, 0, $offset)
                    . strtoupper(str_pad($newItemHex16, 32, 'F', STR_PAD_RIGHT))
                    . substr($invHex, $offset + 32);
                return [
                    'slot' => $targetSlot,
                    'hex'  => $updatedHex,
                ];
            }
        }
    }

    return null;
}

/**
 * Lista imágenes locales disponibles en assets/img/items/ (excluyendo _default.svg).
 */
function listItemImages(): array
{
    $dir = __DIR__ . '/../assets/img/items';
    if (!is_dir($dir)) {
        return [];
    }
    $files = scandir($dir);
    if (!$files) {
        return [];
    }
    $allowedExt = ['png', 'jpg', 'jpeg', 'webp', 'gif', 'svg'];
    $out = [];
    foreach ($files as $f) {
        if ($f === '.' || $f === '..' || $f === '_default.svg') {
            continue;
        }
        $full = $dir . '/' . $f;
        if (!is_file($full)) {
            continue;
        }
        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        if (in_array($ext, $allowedExt, true)) {
            $out[] = 'assets/img/items/' . $f;
        }
    }
    sort($out);
    return $out;
}
