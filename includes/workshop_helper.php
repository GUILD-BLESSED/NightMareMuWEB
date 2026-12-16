<?php
declare(strict_types=1);

/**
 * Helper seguro para el módulo Taller (Workshop) de MuOnline.
 * Lee CashShopData (WCoinC, WCoinP), Character.Inventory y WEB_WORKSHOP_CONFIG.
 */

function wsGetAccountId(): string
{
    return !empty($_SESSION['mu_user']) && is_string($_SESSION['mu_user'])
        ? trim($_SESSION['mu_user'])
        : '';
}

function wsDefaultConfig(): array
{
    return [
        'id'               => 1,
        'coin_type'        => 'WCoinC',
        'max_level'        => 13,
        'price_per_level'  => 15,
        'max_option'       => 7,
        'price_per_option' => 10,
        'allow_luck'       => 1,
        'price_luck'       => 30,
        'allow_skill'      => 1,
        'price_skill'      => 30,
        'max_exc_opts'     => 6,
        'price_per_exc'    => 40,
        'is_active'        => 1,
    ];
}

function wsEnsureConfig(PDO $pdo): array
{
    $defaults = wsDefaultConfig();

    try {
        $stmt = $pdo->query("SELECT TOP 1 * FROM [dbo].[WEB_WORKSHOP_CONFIG] ORDER BY [id] ASC");
        $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        if (is_array($row) && !empty($row)) {
            $cfg = array_merge($defaults, $row);
            $cfg['coin_type'] = in_array((string)$cfg['coin_type'], ['WCoinC', 'WCoinP'], true) ? (string)$cfg['coin_type'] : 'WCoinC';
            $cfg['max_level'] = max(0, min(13, (int)$cfg['max_level']));
            $cfg['price_per_level'] = max(0, (int)$cfg['price_per_level']);
            $cfg['max_option'] = max(0, min(7, (int)$cfg['max_option']));
            $cfg['price_per_option'] = max(0, (int)$cfg['price_per_option']);
            $cfg['allow_luck'] = !empty($cfg['allow_luck']) ? 1 : 0;
            $cfg['price_luck'] = max(0, (int)$cfg['price_luck']);
            $cfg['allow_skill'] = !empty($cfg['allow_skill']) ? 1 : 0;
            $cfg['price_skill'] = max(0, (int)$cfg['price_skill']);
            $cfg['max_exc_opts'] = max(0, min(6, (int)$cfg['max_exc_opts']));
            $cfg['price_per_exc'] = max(0, (int)$cfg['price_per_exc']);
            $cfg['is_active'] = isset($cfg['is_active']) ? ((int)$cfg['is_active'] ? 1 : 0) : 1;
            return $cfg;
        }
    } catch (Throwable $e) {
        // Fallback a defaults si aún no se creó la tabla
    }

    return $defaults;
}

function wsSaveConfig(PDO $pdo, array $data): bool
{
    $coinType       = in_array((string)($data['coin_type'] ?? 'WCoinC'), ['WCoinC', 'WCoinP'], true) ? (string)$data['coin_type'] : 'WCoinC';
    $maxLevel       = max(0, min(13, (int)($data['max_level'] ?? 13)));
    $pricePerLevel  = max(0, (int)($data['price_per_level'] ?? 15));
    $maxOption      = max(0, min(7, (int)($data['max_option'] ?? 7)));
    $pricePerOption = max(0, (int)($data['price_per_option'] ?? 10));
    $allowLuck      = !empty($data['allow_luck']) ? 1 : 0;
    $priceLuck      = max(0, (int)($data['price_luck'] ?? 30));
    $allowSkill     = !empty($data['allow_skill']) ? 1 : 0;
    $priceSkill     = max(0, (int)($data['price_skill'] ?? 30));
    $maxExcOpts     = max(0, min(6, (int)($data['max_exc_opts'] ?? 6)));
    $pricePerExc    = max(0, (int)($data['price_per_exc'] ?? 40));
    $isActive       = !empty($data['is_active']) ? 1 : 0;

    $exists = (int)$pdo->query("SELECT COUNT(*) FROM [dbo].[WEB_WORKSHOP_CONFIG]")->fetchColumn();
    if ($exists > 0) {
        $stmt = $pdo->prepare("
            UPDATE [dbo].[WEB_WORKSHOP_CONFIG]
            SET [coin_type] = :coin_type,
                [max_level] = :max_level,
                [price_per_level] = :price_per_level,
                [max_option] = :max_option,
                [price_per_option] = :price_per_option,
                [allow_luck] = :allow_luck,
                [price_luck] = :price_luck,
                [allow_skill] = :allow_skill,
                [price_skill] = :price_skill,
                [max_exc_opts] = :max_exc_opts,
                [price_per_exc] = :price_per_exc,
                [is_active] = :is_active,
                [updated_at] = GETDATE()
        ");
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO [dbo].[WEB_WORKSHOP_CONFIG]
                ([coin_type], [max_level], [price_per_level], [max_option], [price_per_option],
                 [allow_luck], [price_luck], [allow_skill], [price_skill], [max_exc_opts], [price_per_exc], [is_active], [updated_at])
            VALUES
                (:coin_type, :max_level, :price_per_level, :max_option, :price_per_option,
                 :allow_luck, :price_luck, :allow_skill, :price_skill, :max_exc_opts, :price_per_exc, :is_active, GETDATE())
        ");
    }

    return $stmt->execute([
        ':coin_type'        => $coinType,
        ':max_level'        => $maxLevel,
        ':price_per_level'  => $pricePerLevel,
        ':max_option'       => $maxOption,
        ':price_per_option' => $pricePerOption,
        ':allow_luck'       => $allowLuck,
        ':price_luck'       => $priceLuck,
        ':allow_skill'      => $allowSkill,
        ':price_skill'      => $priceSkill,
        ':max_exc_opts'     => $maxExcOpts,
        ':price_per_exc'    => $pricePerExc,
        ':is_active'        => $isActive,
    ]);
}

function wsDetectCashColumn(PDO $pdo, string $preferred): string
{
    $allowed = ['WCoinC', 'WCoinP'];
    $col = in_array($preferred, $allowed, true) ? $preferred : 'WCoinC';
    try {
        $stmt = $pdo->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = 'CashShopData'");
        $cols = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
        if (is_array($cols) && !empty($cols)) {
            $map = [];
            foreach ($cols as $c) {
                $map[strtolower((string)$c)] = (string)$c;
            }
            if (isset($map[strtolower($col)])) {
                return $map[strtolower($col)];
            }
            if (isset($map['wcoinc'])) {
                return $map['wcoinc'];
            }
            if (isset($map['wcoinp'])) {
                return $map['wcoinp'];
            }
        }
    } catch (Throwable $e) {
        // Fallback
    }
    return $col;
}

function wsDetectCashAccountColumn(PDO $pdo): string
{
    try {
        $stmt = $pdo->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = 'CashShopData'");
        $cols = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
        if (is_array($cols)) {
            $lower = array_map('strtolower', $cols);
            foreach (['accountid', 'memb___id', 'userid', 'account'] as $cand) {
                $idx = array_search($cand, $lower, true);
                if ($idx !== false) {
                    return (string)$cols[$idx];
                }
            }
        }
    } catch (Throwable $e) {
        // Fallback
    }
    return 'AccountID';
}

function wsGetCashBalance(PDO $pdo, string $accountId, string $coinType = 'WCoinC'): int
{
    if ($accountId === '') {
        return 0;
    }
    $accCol = wsDetectCashAccountColumn($pdo);
    $coinCol = wsDetectCashColumn($pdo, $coinType);

    $stmt = $pdo->prepare("SELECT TOP 1 [{$coinCol}] AS bal FROM [dbo].[CashShopData] WHERE [{$accCol}] = :acc");
    $stmt->execute([':acc' => $accountId]);
    $val = $stmt->fetchColumn();
    return $val !== false && $val !== null ? max(0, (int)$val) : 0;
}

function wsGetAllCashBalances(PDO $pdo, string $accountId): array
{
    $res = ['WCoinC' => 0, 'WCoinP' => 0];
    if ($accountId === '') {
        return $res;
    }
    $accCol = wsDetectCashAccountColumn($pdo);
    $cCol = wsDetectCashColumn($pdo, 'WCoinC');
    $pCol = wsDetectCashColumn($pdo, 'WCoinP');

    $sqlParts = ["[{$accCol}]"];
    if ($cCol) $sqlParts[] = "[{$cCol}] AS wcoinc_val";
    if ($pCol && strcasecmp($pCol, $cCol) !== 0) $sqlParts[] = "[{$pCol}] AS wcoinp_val";

    $stmt = $pdo->prepare("SELECT TOP 1 " . implode(', ', $sqlParts) . " FROM [dbo].[CashShopData] WHERE [{$accCol}] = :acc");
    $stmt->execute([':acc' => $accountId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (is_array($row)) {
        $res['WCoinC'] = isset($row['wcoinc_val']) ? max(0, (int)$row['wcoinc_val']) : 0;
        $res['WCoinP'] = isset($row['wcoinp_val']) ? max(0, (int)$row['wcoinp_val']) : 0;
    }
    return $res;
}

function wsGetAccountCharacters(PDO $pdo, string $accountId): array
{
    if ($accountId === '') {
        return [];
    }
    $stmt = $pdo->prepare("
        SELECT [Name]
        FROM [dbo].[Character]
        WHERE [AccountID] = :acc
        ORDER BY [Name] ASC
    ");
    $stmt->execute([':acc' => $accountId]);
    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
    return is_array($rows) ? array_values(array_filter(array_map('strval', $rows))) : [];
}

function wsRawInventoryToBinary(mixed $rawInv): string
{
    if (is_string($rawInv)) {
        if ($rawInv === '') {
            return '';
        }
        // Si viene como cadena hexadecimal tipo '0x...' o 'FF00...'
        if (preg_match('/^0x([0-9a-fA-F]+)$/', $rawInv, $m)) {
            return hex2bin($m[1]) ?: '';
        }
        // Si ya son bytes binarios (contiene bytes no imprimibles o longitud múltiple de 12/16)
        $len = strlen($rawInv);
        if ($len >= 12) {
            return $rawInv;
        }
    }
    return '';
}

function wsDetectSlotSize(int $byteLen): int
{
    // En MuOnline Season 6 / custom files suelen ser 16 bytes por slot; en clásicos 12 bytes
    if ($byteLen > 0 && ($byteLen % 16 === 0)) {
        return 16;
    }
    if ($byteLen > 0 && ($byteLen % 12 === 0)) {
        return 12;
    }
    return ($byteLen >= 16) ? 16 : 12;
}

function wsIsEmptySlot(string $slotBytes): bool
{
    $len = strlen($slotBytes);
    if ($len === 0) {
        return true;
    }
    $allFF = str_repeat("ÿ", $len);
    $all00 = str_repeat(" ", $len);
    if ($slotBytes === $allFF || $slotBytes === $all00) {
        return true;
    }
    // En muchos files de MuOnline, byte 0 = 0xFF y byte 9 = 0xFF indica slot vacío
    $b0 = ord($slotBytes[0]);
    $b9 = ($len > 9) ? ord($slotBytes[9]) : 0xFF;
    if ($b0 === 0xFF && $b9 === 0xFF) {
        return true;
    }
    return false;
}

function wsDecodeItemSlot(int $slotIndex, string $slotBytes, array $catalogMap = []): array
{
    $len = strlen($slotBytes);
    $b0 = $len > 0 ? ord($slotBytes[0]) : 0;
    $b1 = $len > 1 ? ord($slotBytes[1]) : 0;
    $b2 = $len > 2 ? ord($slotBytes[2]) : 0;
    $b7 = $len > 7 ? ord($slotBytes[7]) : 0;

    // Season 6 Ep. 3 stores skill/luck in byte 1 and Life/Excellent in byte 7.
    $isSeason6 = $len >= 16;
    $optionByte = $isSeason6 ? $b7 : ($len > 3 ? ord($slotBytes[3]) : 0);
    $sectionByte = $b7;
    $highByte = $isSeason6 ? ($len > 9 ? ord($slotBytes[9]) : 0) : $sectionByte;
    $sec = ($sectionByte >> 4) & 0x0F;
    $idx = $b0 + (($highByte & 0x08) ? 256 : 0);
    if ($isSeason6 && ($highByte & 0x80)) {
        $sec += 16;
    }

    $level = ($b1 >> 3) & 0x0F;
    $hasSkill = (($b1 & ($isSeason6 ? 0x80 : 0x04)) !== 0) ? 1 : 0;
    $hasLuck = (($b1 & ($isSeason6 ? 0x04 : 0x02)) !== 0) ? 1 : 0;
    $optLow = $b1 & 0x03;
    $optHigh = (($optionByte & 0x40) !== 0) ? 4 : 0;
    $optionLife = min(7, $optLow + $optHigh);

    $excByte = $optionByte & 0x3F;
    $excCount = 0;
    $excBits = [];
    for ($bit = 0; $bit < 6; $bit++) {
        if (($excByte & (1 << $bit)) !== 0) {
            $excCount++;
            $excBits[] = $bit + 1;
        }
    }

    $lookupKey = $sec . ':' . $idx;
    $meta = $catalogMap[$lookupKey] ?? null;
    if ($meta === null && $isSeason6 && $sec >= 16) {
        $catalogSection = $sec & 0x0F;
        $meta = $catalogMap[$catalogSection . ':' . $idx] ?? null;
    }
    $meta ??= $catalogMap[(string)$idx] ?? null;

    $name = is_array($meta) && !empty($meta['name'])
        ? (string)$meta['name']
        : ("Ítem [{$sec}:{$idx}]");

    $img = is_array($meta) && !empty($meta['image'])
        ? (string)$meta['image']
        : 'assets/img/items/_default.svg';

    $catName = is_array($meta) && !empty($meta['sec_name'])
        ? (string)$meta['sec_name']
        : "Sección {$sec}";

    return [
        'slot'        => $slotIndex,
        'sec'         => $sec,
        'idx'         => $idx,
        'name'        => $name,
        'category'    => $catName,
        'image'       => $img,
        'level'       => $level,
        'option_life' => $optionLife,
        'luck'        => $hasLuck,
        'skill'       => $hasSkill,
        'exc_count'   => $excCount,
        'exc_bits'    => $excBits,
        'exc_mask'    => $excByte,
        'hex'         => strtoupper(bin2hex($slotBytes)),
    ];
}

function wsEncodeItemSlot(
    string $originalSlotBytes,
    int $newLevel,
    int $newOptionLife,
    int $newLuck,
    int $newSkill,
    array $newExcBits
): string {
    $len = strlen($originalSlotBytes);
    if ($len < 8) {
        $originalSlotBytes = str_pad($originalSlotBytes, 16, " ");
        $len = 16;
    }

    $bytes = $originalSlotBytes;

    // Nivel (+0..+13)
    $lvl = max(0, min(13, $newLevel));
    // Option / Life (0..7)
    $opt = max(0, min(7, $newOptionLife));
    $optLow = $opt & 0x03;
    $optHigh = ($opt >= 4) ? 0x40 : 0x00;

    $isSeason6 = $len >= 16;
    $luckBit = ($newLuck > 0) ? ($isSeason6 ? 0x04 : 0x02) : 0x00;
    $skillBit = ($newSkill > 0) ? ($isSeason6 ? 0x80 : 0x04) : 0x00;

    $b1 = (($lvl & 0x0F) << 3) | $skillBit | $luckBit | $optLow;
    $bytes[1] = chr($b1);

    // Opciones Excellent (0..6 bits activos)
    $excMask = 0;
    foreach ($newExcBits as $bit) {
        $bit = (int)$bit;
        if ($bit >= 1 && $bit <= 6) {
            $excMask |= (1 << ($bit - 1));
        }
    }

    $optionByteIndex = $isSeason6 ? 7 : 3;
    $optionByteOrig = ord($bytes[$optionByteIndex]);
    if ($isSeason6) {
        $bytes[$optionByteIndex] = chr(($optionByteOrig & 0xF0) | $optHigh | ($excMask & 0x3F));
    } else {
        $bytes[$optionByteIndex] = chr(($optionByteOrig & ~0x7F) | $optHigh | ($excMask & 0x3F));
    }

    return $bytes;
}

function wsGetCharacterInventoryItems(PDO $pdo, string $charName, array $catalogMap = []): array
{
    if ($charName === '') {
        return [];
    }

    $stmt = $pdo->prepare("SELECT TOP 1 [Inventory] FROM [dbo].[Character] WHERE [Name] = :cname");
    $stmt->execute([':cname' => $charName]);
    $raw = $stmt->fetchColumn();

    $bin = wsRawInventoryToBinary($raw);
    if ($bin === '') {
        return [];
    }

    $slotSize = wsDetectSlotSize(strlen($bin));
    $totalSlots = intdiv(strlen($bin), $slotSize);
    $items = [];

    for ($s = 0; $s < $totalSlots; $s++) {
        $chunk = substr($bin, $s * $slotSize, $slotSize);
        if (strlen($chunk) < $slotSize || wsIsEmptySlot($chunk)) {
            continue;
        }
        $items[] = wsDecodeItemSlot($s, $chunk, $catalogMap);
    }

    return $items;
}

function wsCalculateUpgradeCost(array $item, array $cfg, array $request): array
{
    $currentLevel = (int)($item['level'] ?? 0);
    $currentOpt   = (int)($item['option_life'] ?? 0);
    $currentLuck  = (int)($item['luck'] ?? 0);
    $currentSkill = (int)($item['skill'] ?? 0);
    $currentExc   = (int)($item['exc_count'] ?? 0);

    $maxLevelAllowed = min(13, (int)($cfg['max_level'] ?? 13));
    $pricePerLevel   = max(0, (int)($cfg['price_per_level'] ?? 15));

    $maxOptAllowed   = max(0, min(7, (int)($cfg['max_option'] ?? 7)));
    $pricePerOpt     = max(0, (int)($cfg['price_per_option'] ?? 10));

    $allowLuck       = !empty($cfg['allow_luck']);
    $priceLuck       = max(0, (int)($cfg['price_luck'] ?? 30));

    $allowSkill      = !empty($cfg['allow_skill']);
    $priceSkill      = max(0, (int)($cfg['price_skill'] ?? 30));

    $maxExcAllowed   = max(0, min(6, (int)($cfg['max_exc_opts'] ?? 6)));
    $pricePerExc     = max(0, (int)($cfg['price_per_exc'] ?? 40));

    // Nivel objetivo (+0 hasta maxLevelAllowed, nunca baja de nivel actual)
    $targetLevel = isset($request['target_level']) ? (int)$request['target_level'] : $currentLevel;
    $targetLevel = max($currentLevel, min($maxLevelAllowed, $targetLevel));
    $levelSteps  = max(0, $targetLevel - $currentLevel);
    $levelCost   = $levelSteps * $pricePerLevel;

    // Opción Life objetivo (0 hasta maxOptAllowed, nunca baja de opción actual)
    $targetOpt = isset($request['target_option']) ? (int)$request['target_option'] : $currentOpt;
    $targetOpt = max($currentOpt, min($maxOptAllowed, $targetOpt));
    $optSteps  = max(0, $targetOpt - $currentOpt);
    $optCost   = $optSteps * $pricePerOpt;

    // Luck
    $addLuck  = ($allowLuck && $currentLuck === 0 && !empty($request['add_luck'])) ? 1 : 0;
    $luckCost = $addLuck * $priceLuck;

    // Skill
    $addSkill  = ($allowSkill && $currentSkill === 0 && !empty($request['add_skill'])) ? 1 : 0;
    $skillCost = $addSkill * $priceSkill;

    // Opciones Excellent adicionales (0 hasta maxExcAllowed)
    $currentExcBits = array_map('intval', is_array($item['exc_bits'] ?? null) ? $item['exc_bits'] : []);
    $requestedExcBits = is_array($request['target_exc'] ?? null) ? $request['target_exc'] : [];
    $newExcBits = $currentExcBits;
    foreach ($requestedExcBits as $bit) {
        $bit = (int)$bit;
        if ($bit >= 1 && $bit <= 6 && !in_array($bit, $newExcBits, true)) {
            $newExcBits[] = $bit;
        }
    }
    $newExcBits = array_values(array_unique($newExcBits));
    if (count($newExcBits) > $maxExcAllowed) {
        $newExcBits = $currentExcBits;
    }
    $addedExcBits = array_values(array_diff($newExcBits, $currentExcBits));
    $targetExc = count($newExcBits);
    $excSteps  = count($addedExcBits);
    $excCost   = $excSteps * $pricePerExc;

    $totalCost = $levelCost + $optCost + $luckCost + $skillCost + $excCost;
    $hasChanges = $levelSteps > 0 || $optSteps > 0 || $addLuck > 0 || $addSkill > 0 || $excSteps > 0;

    return [
        'valid'         => $hasChanges,
        'total_cost'    => $totalCost,
        'breakdown'     => [
            'level'  => ['from' => $currentLevel, 'to' => $targetLevel, 'steps' => $levelSteps, 'cost' => $levelCost],
            'option' => ['from' => $currentOpt, 'to' => $targetOpt, 'steps' => $optSteps, 'cost' => $optCost],
            'luck'   => ['added' => $addLuck, 'cost' => $luckCost],
            'skill'  => ['added' => $addSkill, 'cost' => $skillCost],
            'exc'    => ['from' => $currentExc, 'to' => $targetExc, 'steps' => $excSteps, 'cost' => $excCost],
        ],
        'new_level'   => $targetLevel,
        'new_option'  => $targetOpt,
        'new_luck'    => ($currentLuck > 0 || $addLuck > 0) ? 1 : 0,
        'new_skill'   => ($currentSkill > 0 || $addSkill > 0) ? 1 : 0,
        'new_exc_cnt' => $targetExc,
        'new_exc_bits' => $newExcBits,
    ];
}

function wsApplyUpgradeTransaction(
    PDO $pdo,
    string $accountId,
    string $charName,
    int $slotIndex,
    array $cfg,
    array $request
): array {
    if (empty($cfg['is_active'])) {
        return ['ok' => false, 'message' => 'El módulo del Taller se encuentra desactivado temporalmente.'];
    }
    if ($accountId === '' || $charName === '') {
        return ['ok' => false, 'message' => 'Cuenta o personaje no válido para aplicar mejoras.'];
    }

    $coinType = in_array((string)($cfg['coin_type'] ?? 'WCoinC'), ['WCoinC', 'WCoinP'], true)
        ? (string)$cfg['coin_type']
        : 'WCoinC';
    $accCol  = wsDetectCashAccountColumn($pdo);
    $coinCol = wsDetectCashColumn($pdo, $coinType);

    $pdo->beginTransaction();
    try {
        global $ADD_POINTS_CONFIG;
        if (!empty($ADD_POINTS_CONFIG['check_online'])) {
            $statusTable = (string)($ADD_POINTS_CONFIG['memb_stat_table'] ?? 'MEMB_STAT');
            $statusAccount = (string)($ADD_POINTS_CONFIG['memb_stat_acc_col'] ?? 'memb___id');
            $statusFlag = (string)($ADD_POINTS_CONFIG['memb_stat_flag_col'] ?? 'ConnectStat');
            $stStatus = $pdo->prepare("SELECT TOP 1 [{$statusFlag}] FROM [{$statusTable}] WITH (UPDLOCK, ROWLOCK) WHERE [{$statusAccount}] = :acc");
            $stStatus->execute([':acc' => $accountId]);
            if ((int)$stStatus->fetchColumn() === 1) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Desconecta tu cuenta del juego antes de modificar el inventario.'];
            }
        }

        // 1. Leer inventario actual del personaje
        $stChar = $pdo->prepare("SELECT TOP 1 [Inventory] FROM [dbo].[Character] WITH (UPDLOCK, ROWLOCK) WHERE [Name] = :cname AND [AccountID] = :acc");
        $stChar->execute([':cname' => $charName, ':acc' => $accountId]);
        $rawInv = $stChar->fetchColumn();

        $bin = wsRawInventoryToBinary($rawInv);
        if ($bin === '') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'No se pudo leer el inventario del personaje seleccionado.'];
        }

        $slotSize = wsDetectSlotSize(strlen($bin));
        $totalSlots = intdiv(strlen($bin), $slotSize);
        if ($slotSize !== 16 || $slotIndex < 0 || $slotIndex >= $totalSlots) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'El inventario no usa el formato de 16 bytes esperado para Season 6 Episodio 3.'];
        }

        $slotBytes = substr($bin, $slotIndex * $slotSize, $slotSize);
        if (strlen($slotBytes) < $slotSize || wsIsEmptySlot($slotBytes)) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'El slot seleccionado está vacío.'];
        }

        $decoded = wsDecodeItemSlot($slotIndex, $slotBytes, []);
        $calc = wsCalculateUpgradeCost($decoded, $cfg, $request);

        if (!$calc['valid']) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'No seleccionaste ninguna mejora válida.'];
        }

        $cost = (int)$calc['total_cost'];

        // 2. Verificar y descontar saldo en CashShopData
        $stCash = $pdo->prepare("SELECT TOP 1 [{$coinCol}] FROM [dbo].[CashShopData] WITH (UPDLOCK, ROWLOCK) WHERE [{$accCol}] = :acc");
        $stCash->execute([':acc' => $accountId]);
        $balRaw = $stCash->fetchColumn();
        if ($balRaw === false || $balRaw === null) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'No se encontró el registro de la cuenta en CashShopData.'];
        }

        $currentBalance = (int)$balRaw;
        if ($currentBalance < $cost) {
            $pdo->rollBack();
            return [
                'ok' => false,
                'message' => "Saldo insuficiente en {$coinType}: tienes {$currentBalance} y la mejora cuesta {$cost}."
            ];
        }

        $newBalance = $currentBalance - $cost;
        $stUpdCash = $pdo->prepare("UPDATE [dbo].[CashShopData] SET [{$coinCol}] = :nbal WHERE [{$accCol}] = :acc");
        $stUpdCash->execute([':nbal' => $newBalance, ':acc' => $accountId]);

        // 3. Codificar nuevo ítem y guardar en Character.Inventory
        $encodedSlot = wsEncodeItemSlot(
            $slotBytes,
            (int)$calc['new_level'],
            (int)$calc['new_option'],
            (int)$calc['new_luck'],
            (int)$calc['new_skill'],
            (array)$calc['new_exc_bits']
        );

        $newBin = substr_replace($bin, $encodedSlot, $slotIndex * $slotSize, $slotSize);

        // Send binary inventory as ASCII hex so PDO_SQLSRV does not translate it as UCS-2 text.
        $newInvHex = '0x' . strtoupper(bin2hex($newBin));
        $stUpdInv = $pdo->prepare("
            UPDATE [dbo].[Character]
            SET [Inventory] = CONVERT(VARBINARY(MAX), :inv_hex, 1)
            WHERE [Name] = :cname AND [AccountID] = :acc
        ");
        $stUpdInv->execute([
            ':inv_hex' => $newInvHex,
            ':cname'   => $charName,
            ':acc'     => $accountId,
        ]);

        $pdo->commit();

        return [
            'ok'           => true,
            'message'      => "Mejora aplicada correctamente en {$charName} (Slot #{$slotIndex}). Se descontaron {$cost} {$coinType}. Nuevo saldo: {$newBalance} {$coinType}.",
            'new_balance'  => $newBalance,
            'coin_type'    => $coinType,
            'cost_applied' => $cost,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'message' => 'Error al aplicar la mejora en SQL Server: ' . $e->getMessage()];
    }
}
