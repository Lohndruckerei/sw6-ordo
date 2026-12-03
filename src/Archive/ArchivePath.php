<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Archive;

/**
 * Pfade und Eingaben des Ordo Archivs (KONZEPT 8a), ohne Shopware testbar.
 * Pfad `{Jahr}/{Bestellnummer}/{Position}/{Version}_{Dateiname}`.
 */
final class ArchivePath
{
    public static function build(int $year, string $orderNumber, string $position, int $version, string $fileName): string
    {
        return \sprintf('%04d/%s/%s/%d_%s', $year, self::segment($orderNumber), self::segment($position), $version, self::fileName($fileName));
    }

    /**
     * Ausweichname, falls unter dem Pfad schon eine Datei liegt (nie überschreiben): Kürzel der Prüfsumme vor der Endung.
     */
    public static function alternative(string $path, string $sha256): string
    {
        $dot = strrpos($path, '.');
        $slash = strrpos($path, '/');
        $suffix = '-' . substr(strtolower($sha256), 0, 8);

        return $dot !== false && $dot > (int) $slash ? substr($path, 0, $dot) . $suffix . substr($path, $dot) : $path . $suffix;
    }

    /**
     * Dateiname ohne Verzeichnisanteile und Steuerzeichen; Umlaute bleiben, gefährliche Zeichen werden zu `_`.
     */
    public static function fileName(string $name): string
    {
        $name = basename(str_replace('\\', '/', trim($name)));
        $name = preg_replace('/[\x00-\x1F\x7F<>:"\/\\\\|?*]+/u', '_', $name) ?? '';
        $name = trim($name, " .\t");
        if (mb_strlen($name) > 150) {
            $dot = strrpos($name, '.');
            $ext = $dot !== false ? mb_substr(substr($name, $dot), 0, 16) : '';
            $name = mb_substr($dot !== false ? substr($name, 0, $dot) : $name, 0, 150 - mb_strlen($ext)) . $ext;
        }

        return $name !== '' ? $name : 'datei';
    }

    /**
     * Verzeichnisteil (Bestellnummer, Position): nur Buchstaben, Ziffern, `.`, `-`, `_`.
     */
    public static function segment(string $value): string
    {
        $value = preg_replace('/[^A-Za-z0-9._-]+/', '_', trim($value)) ?? '';
        $value = trim($value, '._');

        return $value !== '' ? $value : '_';
    }

    /**
     * Prüft und vereinheitlicht die Angaben aus `ArchiveService::store()` (Vertrag INTEGRATION „Ordo Archiv (Q21)“).
     *
     * @param array<string, mixed> $file
     *
     * @return array{orderId: string, lineItemId: string, source: string, kind: string, version: int, name: string, sha256: string, mimeType: ?string}
     */
    public static function normalize(array $file, array $sources): array
    {
        $id = static function (string $key) use ($file): string {
            $value = $file[$key] ?? null;
            if (!\is_string($value) || !preg_match('/^[0-9a-f]{32}$/i', $value)) {
                throw new \InvalidArgumentException(\sprintf('Archiv: „%s“ fehlt oder ist keine ID.', $key));
            }

            return strtolower($value);
        };
        $source = \is_string($file['source'] ?? null) ? strtolower(trim($file['source'])) : '';
        if (!\in_array($source, $sources, true)) {
            throw new \InvalidArgumentException(\sprintf('Archiv: Herkunft „%s“ unbekannt (erlaubt: %s).', $source, implode(', ', $sources)));
        }
        $kind = \is_string($file['kind'] ?? null) ? strtolower(trim($file['kind'])) : '';
        if (!preg_match('/^[a-z][a-z0-9_]{0,31}$/', $kind)) {
            throw new \InvalidArgumentException(\sprintf('Archiv: Art „%s“ ungültig (z. B. artwork, job_sheet, proof).', $kind));
        }
        $version = $file['version'] ?? 1;
        if (\is_string($version) && ctype_digit($version)) {
            $version = (int) $version;
        }
        if (!\is_int($version) || $version < 1) {
            throw new \InvalidArgumentException('Archiv: Version muss eine ganze Zahl ab 1 sein.');
        }
        $name = \is_string($file['name'] ?? null) ? trim($file['name']) : '';
        if ($name === '') {
            throw new \InvalidArgumentException('Archiv: Dateiname fehlt.');
        }
        $sha256 = \is_string($file['sha256'] ?? null) ? strtolower(trim($file['sha256'])) : '';
        if (!preg_match('/^[0-9a-f]{64}$/', $sha256)) {
            throw new \InvalidArgumentException('Archiv: sha256 fehlt oder ist ungültig (64 Hex-Zeichen).');
        }
        $mimeType = \is_string($file['mimeType'] ?? null) && trim($file['mimeType']) !== '' ? mb_substr(trim($file['mimeType']), 0, 255) : null;

        return [
            'orderId' => $id('orderId'),
            'lineItemId' => $id('lineItemId'),
            'source' => $source,
            'kind' => $kind,
            'version' => $version,
            'name' => mb_substr($name, 0, 255),
            'sha256' => $sha256,
            'mimeType' => $mimeType,
        ];
    }
}
