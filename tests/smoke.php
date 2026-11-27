<?php

declare(strict_types=1);

require __DIR__ . '/../src/Http.php';
require __DIR__ . '/../src/PeppolDir.php';
require __DIR__ . '/../src/ProviderCatalog.php';

use Santa77\PeppolDir\PeppolDir;

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$id = '0245:1081496658';
$participant = 'iso6523-actorid-upis::' . $id;
$name = 'rsayat6v7dgyqtyj4k73jwyg7w7pbrwir3j7vcdrznvbngj3b2aq.iso6523-actorid-upis.participant.sml.prod.tech.peppol.org';
$question = ['name' => $name . '.', 'type' => 35];
$dns = static fn (array $data): array => [200, json_encode($data), null];
$negative = $dns(['Status' => 3, 'Question' => [$question], 'Authority' => [[
    'name' => 'participant.sml.prod.tech.peppol.org.',
    'type' => 6,
]]]);
$registered = $dns(['Status' => 0, 'Question' => [$question], 'Answer' => [[
    'name' => $name . '.',
    'type' => 35,
    'data' => '100 10 "U" "Meta:SMP" "!^.*$!https://smp.example.org!" .',
]]]);

$group = 'https://smp.example.org/' . rawurlencode($participant);
$metadata = $group . '/services/' . rawurlencode(PeppolDir::INVOICE);
$document = htmlspecialchars(explode('::', PeppolDir::INVOICE, 2)[1], ENT_XML1);
$redirect = 'https://provider.example.org/metadata';
$fixtures = [
    'https://cloudflare-dns.com/dns-query?name=' . $name . '&type=NAPTR' => $registered,
    $group => [200, <<<XML
        <ServiceGroup xmlns="http://busdox.org/serviceMetadata/publishing/1.0/">
          <ParticipantIdentifier scheme="iso6523-actorid-upis">0245:1081496658</ParticipantIdentifier>
          <ServiceMetadataReferenceCollection><ServiceMetadataReference href="$metadata"/></ServiceMetadataReferenceCollection>
        </ServiceGroup>
        XML, null],
    $metadata => [200, '<SignedServiceMetadata><ServiceMetadata><Redirect href="' . $redirect . '"/></ServiceMetadata></SignedServiceMetadata>', null],
    $redirect => [200, <<<XML
        <SignedServiceMetadata><ServiceMetadata><ServiceInformation>
          <ParticipantIdentifier scheme="iso6523-actorid-upis">0245:1081496658</ParticipantIdentifier>
          <DocumentIdentifier scheme="busdox-docid-qns">$document</DocumentIdentifier>
          <ProcessList><Process>
            <ProcessIdentifier scheme="cenbii-procid-ubl">urn:fdc:peppol.eu:2017:poacc:billing:01:1.0</ProcessIdentifier>
            <ServiceEndpointList><Endpoint transportProfile="peppol-transport-as4-v2_0">
              <EndpointReference><Address>https://as4.example.org/as4</Address></EndpointReference>
              <ServiceDescription>Example Access Point</ServiceDescription>
            </Endpoint></ServiceEndpointList>
          </Process></ProcessList>
        </ServiceInformation></ServiceMetadata></SignedServiceMetadata>
        XML, null],
];

$lookup = new PeppolDir(static function (string $url) use ($fixtures): array {
    return $fixtures[$url] ?? throw new LogicException('Unexpected fixture request: ' . $url);
});
$result = $lookup->lookup('sk1081496658', includeDirectory: false);
check($result['registration'] === 'registered', 'Expected SML registration.');
check($result['acceptsInvoice'] === true, 'Expected invoice capability.');
check($result['accessPoints'][0]['host'] === 'as4.example.org', 'Expected redirected AS4 endpoint.');

$missing = new PeppolDir(static fn (string $url): array => $negative);
check($missing->lookup($id)['registration'] === 'not_registered', 'Expected double-confirmed negative.');
$unknown = new PeppolDir(static fn (string $url): array =>
    str_contains($url, 'dns.google') ? [503, '', null] : $negative
);
check($unknown->lookup($id)['registration'] === 'unknown', 'Resolver failure must not count as a negative.');

$broken = new PeppolDir(static fn (string $url): array => $url === $group ? [404, '', null] : $registered);
$result = $broken->lookup($id, includeDirectory: false);
check($result['registration'] === 'registered' && $result['smpStatus'] === 'not_found'
    && $result['acceptsInvoice'] === null, 'SMP 404 must not overwrite SML registration.');

$directory = new PeppolDir(static fn (string $url): array => $dns(['matches' => [[
    'participantID' => ['scheme' => 'iso6523-actorid-upis', 'value' => $id],
    'entities' => [['name' => [['name' => 'Example company']], 'countryCode' => 'SK', 'regDate' => '2026-01-01']],
]]]));
check($directory->searchByName('Example company')[$id]['entities'][0]['name'] === 'Example company', 'Expected Directory candidate.');

$order = 'busdox-docid-qns::urn:oasis:names:specification:ubl:schema:xsd:Order-2::Order##urn:example:order::2.1';
check(PeppolDir::documentLabel($order) === 'Order', 'Expected readable label for a generic UBL document.');
check(PeppolDir::documentLabel('busdox-docid-qns::urn:ubl::ApplicationResponse##urn:example:mlr:3::2.1')
    === 'Potvrdenka o spracovaní (MLR)', 'Expected dedicated MLR label.');

$withEndpoints = $lookup->lookup($id, includeDirectory: false, allEndpoints: true);
check($withEndpoints['documents'][0]['accessPoints'][0]['host'] === 'as4.example.org', 'Expected per-document endpoints.');
$withEndpoints['documents'][0]['accessPoints'][0]['provider'] = 'Asseco Solutions, a.s.';
$withEndpoints['documents'][] = ['id' => $order, 'label' => 'Order', 'accessPoints' => []];
$catalog = $lookup->providers([$withEndpoints]);
$byId = array_column($catalog['providers'], null, 'id');
check(count($byId) === 102 && $byId['EFSK000001']['capabilityStatus'] === 'unknown', 'Expected the official catalog with unknown capabilities.');
check(count($byId['EFSK000010']['capabilities']) === 1
    && $byId['EFSK000010']['capabilities'][0]['id'] === PeppolDir::INVOICE
    && $byId['EFSK000010']['capabilities'][0]['status'] === 'observed', 'Expected provider attribution for only the observed document.');
check(count($byId['EFSK000031']['capabilities']) === 5, 'Expected cited Verteco observations.');

$searchFixtures = new PeppolDir(static function (string $url) use ($fixtures): array {
    if (str_starts_with($url, 'https://directory.peppol.eu/')) {
        return [200, json_encode(['matches' => [[
            'participantID' => ['scheme' => 'iso6523-actorid-upis', 'value' => '0245:1081496658'],
            'entities' => [['name' => [['name' => 'Example company']], 'countryCode' => 'SK']],
        ]]]), null];
    }
    return $fixtures[$url] ?? throw new LogicException('Unexpected search request: ' . $url);
});
$search = $searchFixtures->search('Example company');
check($search['results'][0]['documents'][0]['id'] === PeppolDir::INVOICE, 'Expected live documents in name search.');

echo "Smoke tests passed.\n";
