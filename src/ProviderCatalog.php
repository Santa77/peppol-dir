<?php

declare(strict_types=1);

namespace Santa77\PeppolDir;

/** @internal */
final class ProviderCatalog
{
    /** Po koľkých dňoch od `asOf` sa zoznam Finančnej správy považuje za zastaraný. */
    public const STALE_AFTER_DAYS = 90;

    public static function read(iterable $observations): array
    {
        $catalog = json_decode(file_get_contents(__DIR__ . '/../data/providers-sk.json'), true, flags: JSON_THROW_ON_ERROR);
        $asOf = \DateTimeImmutable::createFromFormat('!Y-m-d', $catalog['asOf'], new \DateTimeZone('UTC'));
        $age = $asOf === false ? null : max(0, (int) $asOf->diff(new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->days);
        $catalog['ageDays'] = $age;
        $catalog['stale'] = $age === null || $age > self::STALE_AFTER_DAYS;
        $providers = [];
        $byOrganization = [];
        foreach ($catalog['providers'] as $provider) {
            $id = $provider['id'];
            $byOrganization[self::organizationKey($provider['name'])][] = $id;
            $providers[$id] = $provider + ['capabilities' => [], 'capabilityStatus' => 'unknown'];
        }

        $profile = 'urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:selfbilling:3.0';
        $ubl = 'busdox-docid-qns::urn:oasis:names:specification:ubl:schema:xsd:';
        $published = [
            PeppolDir::INVOICE,
            PeppolDir::CREDIT_NOTE,
            $ubl . 'Invoice-2::Invoice##' . $profile . '::2.1',
            $ubl . 'CreditNote-2::CreditNote##' . $profile . '::2.1',
            $ubl . 'ApplicationResponse-2::ApplicationResponse##urn:peppol:edec:mls:1.0::2.1',
        ];
        foreach (isset($providers['EFSK000031']) ? $published : [] as $documentId) {
            $providers['EFSK000031']['capabilities'][$documentId] = self::capability($documentId, [
                'source' => 'https://www.epostari.sk/digitalni-postari/vfaktura/',
                'status' => 'reported_observation',
            ]);
        }

        if (isset($providers['EFSK000012'])) {
            $providers['EFSK000012']['capabilities'][PeppolDir::INVOICE] = self::capability(PeppolDir::INVOICE, [
                'source' => 'https://www.epostari.sk/digitalni-postari/uctujem-si/',
                'status' => 'reported_observation',
            ]);
        }

        foreach ($observations as $result) {
            if (($result['smpStatus'] ?? null) !== 'available') {
                continue;
            }
            foreach ($result['documents'] as $document) {
                $documentId = $document['id'];
                $endpoints = $document['accessPoints'] ?? (
                    $documentId === $result['endpointDocument'] ? $result['accessPoints'] : []
                );
                foreach ($endpoints as $endpoint) {
                    $organization = $endpoint['provider'] ?? null;
                    $matches = is_string($organization)
                        ? ($byOrganization[self::organizationKey($organization)] ?? [])
                        : [];
                    if (count($matches) !== 1) {
                        continue;
                    }
                    $providerId = $matches[0];
                    $timestamp = $result['checkedAt'];
                    $current = $providers[$providerId]['capabilities'][$documentId]['checkedAt'] ?? '';
                    if ($current <= $timestamp) {
                        $providers[$providerId]['capabilities'][$documentId] = self::capability($documentId, [
                            'status' => 'observed',
                            'source' => 'smp',
                            'checkedAt' => $timestamp,
                            'endpointHost' => $endpoint['host'],
                        ]);
                    }
                }
            }
        }

        foreach ($providers as &$provider) {
            $provider['capabilities'] = array_values($provider['capabilities']);
            if ($provider['capabilities'] !== []) {
                $provider['capabilityStatus'] = 'partial';
            }
        }
        unset($provider);
        $catalog['providers'] = array_values($providers);
        return $catalog;
    }

    private static function capability(string $id, array $evidence): array
    {
        return [
            'id' => $id,
            'label' => PeppolDir::documentLabel($id),
            'direction' => 'receive',
        ] + $evidence;
    }

    private static function organizationKey(string $name): string
    {
        return strtolower(preg_replace('/[\s.,]+/u', '', $name));
    }
}
