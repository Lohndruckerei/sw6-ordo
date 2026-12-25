<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/**
 * `ordo.position.moved` (Vertrag 1.52, admin-api.md 5.34.9): nach jeder Verschiebung, jedem Rückgängig und „Zurück an Absender“.
 * Werte unter `getValues()['move']`: `moveId`, `batchId`, `kind` (move|fetch|undo|return; `fetch` ab 1.53.7 = „Zu mir holen“), `undoOfMoveId`,
 * `returnOfMoveId`, `level`, `positionId`, `lineItemId`, `orderId`, `fromWorkspaceId`, `fromStationId`, `toWorkspaceId`, `toStationId`, `toSection`,
 * `toPlugin`, `reason`, `text`, `actor`, `eventId`, ab 1.53.7 `byUserName` (wer verschoben bzw. geholt hat). Nur zur Information (ausgeführt hat Ordo vorher über `ordo.position_path.execute`); keine Shopware-Mail.
 */
class PositionMovedEvent extends OrdoPathFlowEvent
{
    public const EVENT_NAME = 'ordo.position.moved';
    public const VALUES_KEY = 'move';
}
