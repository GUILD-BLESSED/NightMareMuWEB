<?php
require_once __DIR__ . '/../includes/db.php';

// 1. Liberar puntos en Escrow que ya cumplieron 24 horas -> Pasan a RMT_Withdrawable
$stmtEscrow = $pdo->query("SELECT * FROM RMT_EscrowLogs WHERE Status = 0 AND ReleaseDate <= GETDATE()");
while ($row = $stmtEscrow->fetch()) {
    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE MEMB_INFO SET RMT_Pending = RMT_Pending - ?, RMT_Withdrawable = RMT_Withdrawable + ? WHERE memb___id = ?")
            ->execute([$row['NetPoints'], $row['NetPoints'], $row['SellerAccount']]);
        $pdo->prepare("UPDATE RMT_EscrowLogs SET Status = 1 WHERE EscrowID = ?")->execute([$row['EscrowID']]);
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
    }
}

// 2. Expirar ofertas de más de 3 días y devolver ítems/personajes a su dueño
$stmtExp = $pdo->query("SELECT * FROM RMT_Market WHERE Status = 0 AND DateExpires <= GETDATE()");
while ($offer = $stmtExp->fetch()) {
    $pdo->beginTransaction();
    try {
        if ($offer['ListingType'] === 'ITEM') {
            $dec = decodeMuItem($offer['ItemHex']);
            $pdo->prepare("INSERT INTO RMT_WebBank (AccountID, ItemHex, ItemName, ItemCategory, ItemIndex, ItemLevel, ItemSerial) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([$offer['SellerAccount'], $offer['ItemHex'], $offer['ItemName'], $dec['category']??0, $dec['index']??0, $dec['level']??0, $offer['ItemSerial']]);
        } elseif ($offer['ListingType'] === 'CHARACTER') {
            // Devolver personaje al vendedor si tiene espacio
            $pdo->prepare("UPDATE Character SET AccountID = ? WHERE Name = ?")->execute([$offer['SellerAccount'], $offer['CharacterName']]);
            $stmtAc = $pdo->prepare("SELECT * FROM AccountCharacter WHERE Id = ?");
            $stmtAc->execute([$offer['SellerAccount']]);
            $ac = $stmtAc->fetch();
            if ($ac) {
                for ($i = 1; $i <= 5; $i++) {
                    if (empty($ac["GameID{$i}"])) {
                        $pdo->prepare("UPDATE AccountCharacter SET GameID{$i} = ? WHERE Id = ?")->execute([$offer['CharacterName'], $offer['SellerAccount']]);
                        break;
                    }
                }
            }
        }
        $pdo->prepare("UPDATE RMT_Market SET Status = 2 WHERE MarketID = ?")->execute([$offer['MarketID']]);
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
    }
}
?>
