<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Pricing\CashRoundingConfig;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Kontext einer Bestellung für Kundenmails (bis Vertrag 1.44 in PaymentReminderService, ab E-3 eigenständig): Sprache der Bestellung
 * vorn in der languageIdChain, dann die des Aufrufers (Systemsprache), Währung, Regeln, Steuerstatus und Rundung der Bestellung;
 * Quelle (Benutzer bzw. System) bleibt. So kommen Mail-Vorlagen in der Sprache des Kunden, auch aus geplanten Tasks (CLI-Kontext).
 */
final class OrderContext
{
    /**
     * @param array<string, mixed> $file Bestellung mit `languageId`, `ruleIds`, `currencyId`, `currencyFactor`, `taxStatus`, `itemRounding`
     */
    public static function of(array $file, Context $context): Context
    {
        $chain = $context->getLanguageIdChain();
        if (\is_string($file['languageId'] ?? null) && Uuid::isValid($file['languageId'])) {
            $chain = array_values(array_unique(array_merge([$file['languageId']], $chain)));
        }
        $rounding = $file['itemRounding'] ?? null;
        $orderContext = new Context(
            $context->getSource(),
            \is_array($file['ruleIds'] ?? null) ? $file['ruleIds'] : $context->getRuleIds(),
            \is_string($file['currencyId'] ?? null) && Uuid::isValid($file['currencyId']) ? $file['currencyId'] : $context->getCurrencyId(),
            $chain,
            $context->getVersionId(),
            (float) ($file['currencyFactor'] ?? $context->getCurrencyFactor()),
            true,
            \is_string($file['taxStatus'] ?? null) && $file['taxStatus'] !== '' ? $file['taxStatus'] : $context->getTaxState(),
            \is_array($rounding) ? new CashRoundingConfig((int) ($rounding['decimals'] ?? 2), (float) ($rounding['interval'] ?? 0.01), (bool) ($rounding['roundForNet'] ?? true)) : $context->getRounding()
        );
        $orderContext->addState(...$context->getStates());
        $orderContext->addExtensions($context->getExtensions());

        return $orderContext;
    }
}
