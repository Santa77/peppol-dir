<?php

declare(strict_types=1);

namespace Santa77\PeppolDir;

/**
 * Typovaný pohľad na výsledok lookup(). Získaš ho cez PeppolDir::check() alebo LookupResult::from().
 *
 * @phpstan-type AccessPoint array{url: string, host: string, processId: string, transportProfile: string, provider: ?string, description: ?string, certificateCommonName: ?string}
 */
final class LookupResult
{
    /**
     * @param list<array<string, mixed>> $documents
     * @param list<array<string, mixed>> $accessPoints
     * @param array<string, mixed>|null $directory
     * @param list<string> $issues
     * @param array<string, mixed> $raw
     */
    private function __construct(
        public readonly string $peppolId,
        public readonly string $checkedAt,
        public readonly Registration $registration,
        public readonly ?string $smpUrl,
        public readonly SmpStatus $smpStatus,
        public readonly ?bool $acceptsInvoice,
        public readonly array $documents,
        public readonly array $accessPoints,
        public readonly ?string $endpointDocument,
        public readonly ?array $directory,
        public readonly array $issues,
        public readonly bool $fromCache,
        private readonly array $raw,
    ) {
    }

    /** @param array<string, mixed> $r výsledok PeppolDir::lookup() */
    public static function from(array $r): self
    {
        return new self(
            $r['peppolId'],
            $r['checkedAt'],
            Registration::from($r['registration']),
            $r['smpUrl'],
            SmpStatus::from($r['smpStatus']),
            $r['acceptsInvoice'],
            $r['documents'],
            $r['accessPoints'],
            $r['endpointDocument'],
            $r['directory'],
            $r['issues'],
            $r['fromCache'] ?? false,
            $r,
        );
    }

    /** Pôvodné pole tak, ako ho vracia lookup(). */
    public function toArray(): array
    {
        return $this->raw;
    }

    public function isRegistered(): bool
    {
        return $this->registration === Registration::Registered;
    }

    /** Prvý názov subjektu z Directory, ak je známy. */
    public function name(): ?string
    {
        return $this->directory['entities'][0]['name'] ?? null;
    }

    /** Prijíma subjekt doklad s týmto úplným identifikátorom (napr. PeppolDir::CREDIT_NOTE)? */
    public function canReceive(string $documentId): bool
    {
        return in_array($documentId, $this->documentIds(), true);
    }

    /** @return list<string> */
    public function documentIds(): array
    {
        return array_column($this->documents, 'id');
    }

    /**
     * AS4 endpointy pre doklad. Bez parametra pre `endpointDocument`. Pre iný doklad vyžadujú
     * údaje lookup(..., allEndpoints: true), inak vráti prázdne pole.
     *
     * @return list<array<string, mixed>>
     */
    public function endpoints(?string $documentId = null): array
    {
        $documentId ??= $this->endpointDocument;
        if ($documentId === null) {
            return [];
        }
        foreach ($this->documents as $document) {
            if ($document['id'] === $documentId && isset($document['accessPoints'])) {
                return $document['accessPoints'];
            }
        }
        return $documentId === $this->endpointDocument ? $this->accessPoints : [];
    }

    /** Prvý aktívny AS4 endpoint pre doklad, alebo null. */
    public function bestEndpoint(?string $documentId = null): ?array
    {
        return $this->endpoints($documentId)[0] ?? null;
    }

    /** @return list<string> organizácie z certifikátov AS4 endpointov (poštári) */
    public function providers(): array
    {
        $names = [];
        foreach ($this->accessPoints as $point) {
            if (is_string($point['provider'] ?? null)) {
                $names[] = $point['provider'];
            }
        }
        return array_values(array_unique($names));
    }

    public function hasIssue(string $code): bool
    {
        return in_array($code, $this->issues, true);
    }
}
