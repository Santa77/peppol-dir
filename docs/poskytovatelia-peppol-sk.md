# Poskytovatelia Peppol (SR): overenie endpointov a API

Zoznam: 104 certifikovaných poskytovateľov doručovacej služby (Finančná správa, stav k 2026-11-25).
Vygenerované 2026-11-30 zo živých dát a sond (nie je súčasťou balíka, len podklad).

## Čo tabuľka znamená a čo nie

- **AS4 endpoint** je skutočný základ Peppol. Publikuje sa v SMP **pre každého účastníka**, nie pre poskytovateľa,
  preto ho vieme zistiť len cez známe Peppol ID konkrétneho zákazníka poskytovateľa. Overené je to pre troch poskytovateľov
  cez ich zákazníkov: Asseco Solutions (Penta Hospitals), Flowis (Obec Ožďany) a Verteco (Martin Nvoška AUTO - AGRO).
  Pri ostatných je „bez dát“, čo **neznamená**, že endpoint nemajú. Dáta rozšíriš cez
  `providers($observations)` s ďalšími Peppol ID zákazníkov poštárov.
- **SAPI-SK** (sapi-sk.sk) je komunitná špecifikácia v1.0 rozhrania medzi softvérom a Access Pointom (`/sapi/auth/token`,
  `/sapi/document/send|receive`). Nie je to povinný štandard Peppol ani požiadavka Finančnej správy a nemá centrálny zoznam
  ani discovery mechanizmus (základná URL je relatívna `/sapi` na serveri poskytovateľa). Stĺpec ukazuje, či
  `GET https://<web poskytovateľa>/sapi/auth/token/status` vrátil SAPI chybovú odpoveď. **Neúspech nie je dôkaz nesúladu**:
  poskytovateľ môže SAPI prevádzkovať na inej doméne (napr. `api.`), alebo ho ešte neimplementoval.
- **Odkazy na API/dokumentáciu** sú heuristika z odkazov na domovskej stránke (api, developer, docs, swagger...), nie overená
  dokumentácia. „—“ znamená, že sa na domovskej stránke nenašiel žiadny.

## Súhrn

- SAPI-SK odpoveď na `/sapi` na webe poskytovateľa: **0 zo 104**.
- Živo overený AS4 endpoint: **3 zo 104** (Asseco Solutions, Flowis, Verteco). ePošťák (Kaja Solutions) má len hlásené pozorovanie.
- Domovská stránka obsahuje odkaz na API/docs: 38 zo 104.

| ID | Poskytovateľ | Krajina | Web | AS4 endpoint (Peppol) | SAPI-SK `/sapi` | Odkazy na API/docs (heuristika) |
| --- | --- | --- | --- | --- | --- | --- |
| EFSK000001 | Editel S.A | Poľsko | [web](https://www.editelgroup.com) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000002 | MRP-Company, spol. s r.o. | Slovenská republika | [web](https://www.mrp.sk) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000003 | Ionite B.V | Holandsko | [web](https://ionite.net) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000004 | MIBFORMA a.s. | Slovenská republika | [web](https://www.mibforma.sk) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000005 | hekura cz s.r.o. | Česká republika | [web](https://www.hekura.cz) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000006 | STORMWARE s.r.o. | Česká republika | [web](https://www.stormware.cz) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000007 | ESO9 international a.s. | Česká republika | [web](https://www.eso9.cz) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000008 | Flowis, s.r.o. | Slovenská republika | [web](https://postarflowis.sk) | **áno** – živé SMP, 4 dokladov, `app.postarflowis.sk` | nenájdené (HTTP 404) | — |
| EFSK000009 | Doklado s.r.o. | Slovenská republika | [web](https://www.doklado.com) | bez dát | nenájdené (HTTP 404) | [odkaz](https://doklado.com/sk/vystavenie-faktur-cez-api), [odkaz](https://doklado.com/sk/abra-flexi), [odkaz](https://doklado.com/sk/mksoft) |
| EFSK000010 | Asseco Solutions, a.s. | Slovenská republika | [web](https://www.assecosolutions.sk) | **áno** – živé SMP, 14 dokladov, `api.apex.qasida.sk` | nenájdené (HTTP 404) | — |
| EFSK000011 | SOFTIP, a. s. | Slovenská republika | [web](https://www.softip.sk) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000012 | Kaja Solutions s. r. o. | Slovenská republika | [web](https://www.epostak.sk) | hlásené (zdroj poštára), SMP nepotvrdené | nenájdené (HTTP 404) | [odkaz](https://epostak.sk/api-integracia), [odkaz](https://epostak.sk/uctovny-program) |
| EFSK000013 | Foaf s.r.o. | Slovenská republika | [web](https://www.foaf.sk) | bez dát | nenájdené (HTTP 404) | [odkaz](https://www.foaf.sk/dokumentacia) |
| EFSK000014 | Lhosting, s.r.o. | Slovenská republika | [web](https://www.datahosting.sk) | bez dát | nenájdené (HTTP 200) | — |
| EFSK000015 | PricewaterhouseCoopers Magyarország Kft. | Maďarsko | [web](https://www.pwc.com/hu/en.html) | bez dát | nenájdené (HTTP 404) | web nedostupný |
| EFSK000016 | EDICOM CAPITAL S.L. | Španielsko | [web](https://www.edicomgroup.com) | bez dát | nenájdené (HTTP 404) | [odkaz](https://edicomgroup.com/connectors), [odkaz](https://edicomgroup.com/resources/webinars/edi-api-amazon-vendor-seller) |
| EFSK000017 | GRiT, s.r.o. | Česká republika | [web](https://www.grit.eu) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000018 | thinkio s. r. o. | Slovenská republika | [web](https://fakturix.sk/) | bez dát | nenájdené (HTTP 404) | [odkaz](https://app.fakturix.sk/api-docs.html), [odkaz](https://fakturix.sk/sk/api-integracia) |
| EFSK000019 | Pagero AB | Švédsko | [web](https://europe.thomsonreuters.com/se) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000020 | Ernst & Young, s. r. o. | Slovenská republika | [web](https://www.ey.com/sk_sk) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000021 | EVERIFIN s. r. o. | Slovenská republika | [web](https://everifin.com) | bez dát | nenájdené (HTTP 404) | [odkaz](https://www.everifin.com/api-integrations) |
| EFSK000022 | BILLIT | Belgicko | [web](https://www.billit.eu/en-int/) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000023 | Qvalia AB | Švédsko | [web](https://www.qvalia.com) | bez dát | nenájdené (HTTP 404) | [odkaz](https://qvalia.com/api-developer-tools/), [odkaz](https://qvalia.com/features/invoicing-api/), [odkaz](https://qvalia.com/features/order-api/) |
| EFSK000024 | SLOVAKODATA, a.s. | Slovenská republika | [web](https://www.slovakodata.sk) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000025 | ReSOFT s.r.o. | Slovenská republika | [web](https://www.refis.sk) | bez dát | nenájdené (HTTP 404) | [odkaz](https://www.refis.sk/flow/Vyhody-pre-developerov-a-stavebne-firmy) |
| EFSK000026 | All Soft Corp s.r.o. | Slovenská republika | [web](https://www.allsoftcorp.com) | bez dát | nenájdené (HTTP 308) | web nedostupný |
| EFSK000027 | Archiles, s.r.o. | Slovenská republika | [web](https://www.archiles.sk) | bez dát | nenájdené (HTTP 404) | [odkaz](https://api.test.archiles.sk/docs/) |
| EFSK000028 | eFaktura s. r. o. | Slovenská republika | [web](https://www.efaktura.sk) | bez dát | nenájdené (HTTP 308) | web nedostupný |
| EFSK000029 | Efakturuj, s. r. o. | Slovenská republika | [web](https://www.efakturuj.sk) | bez dát | nenájdené (HTTP 404) | [odkaz](https://docs.efakturuj.sk), [odkaz](https://www.efakturuj.sk/firmy#company-api), [odkaz](https://docs.efakturuj.sk/openapi) |
| EFSK000030 | AIMTEC a. s. | Česká republika | [web](https://www.aimtecglobal.com) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000031 | Verteco digital services, s. r. o. | Slovenská republika | [web](https://www.verteco.digital/sk) | **áno** – živé SMP, 6 dokladov, `peppol.verteco.digital` | nenájdené (HTTP 404) | [odkaz](https://peppol.verteco.digital/docs?utm_source=www&amp;utm_medium=header-mega&amp;utm_campaign=peppol&amp;utm_content=sk), [odkaz](https://www.medisora.sk/?utm_source=www&amp;utm_medium=home-card&amp;utm_campaign=medisora&amp;utm_content=sk), [odkaz](https://alven.sk/?utm_source=www&amp;utm_medium=products-section&amp;utm_campaign=own-products&amp;utm_content=sk) |
| EFSK000032 | Fitek s.r.o | Slovenská republika | [web](https://www.fitek.sk) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000033 | CONSEIL RECUPERATION TVA | Francúzsko | [web](https://vatit.com/) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000034 | eConnect International B.V. | Holandsko | [web](https://www.everbinding.nl) | bez dát | nenájdené (HTTP 200) | [odkaz](https://econnect.eu/nl/docs), [odkaz](https://econnect.eu/nl/docs/developers), [odkaz](https://econnect.eu/nl/docs/kennis/peppol/wat-is-peppol/peppol-uitleg) |
| EFSK000035 | Deloitte CE Business Delivery Solutions s.r.o. | Česká republika | [web](https://www.deloitte.com) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000036 | Comarch S.A. | Poľsko | [web](https://www.comarch.com) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000037 | SNI, informacijske tehnologije, d.o.o. | Slovinsko | [web](https://snitechnology.net) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000038 | Digital Technologies Srl Società Benefit | Taliansko | [web](https://digtechs.com/) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000039 | Fakturovo, s. r. o. | Slovenská republika | [web](https://www.fakturovo.sk/) | bez dát | nenájdené (HTTP 404) | [odkaz](https://api.fakturovo.sk/docs/api/), [odkaz](https://www.fakturovo.sk/digitalny-postar-api/) |
| EFSK000040 | SAP SE | Nemecko | [web](https://www.sap.com) | bez dát | nenájdené (HTTP 403) | web nedostupný |
| EFSK000041 | Markant Services International GmbH | Nemecko | [web](https://www.markant.com/en/) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000042 | Dativery s.r.o. | Česká republika | [web](https://www.dativery.com) | bez dát | nenájdené (HTTP 404) | [odkaz](https://www.dativery.com/cs/app/upgates-api/), [odkaz](https://www.dativery.com/cs/scenario/upgates-api-to-flexibee/), [odkaz](https://www.dativery.com/cs/scenario/shoptet-to-flexibee/) |
| EFSK000043 | cbs Corporate Business Solutions Unternehmensberatung GmbH | Nemecko | [web](https://www.cbs-consulting.com) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000044 | eFakturacia.com s.r.o. | Slovenská republika | [web](https://www.efakturacia.com) | bez dát | nenájdené (HTTP 406) | [odkaz](https://efakturacia.com/api) |
| EFSK000045 | EXALOGIC, s.r.o. | Slovenská republika | [web](https://exalogic.sk/) | bez dát | nenájdené (HTTP 404) | [odkaz](https://exalogic.sk/dokumentacia-a-podpora/), [odkaz](https://exalogic.sk/webservices-api/) |
| EFSK000046 | Vcom, spol. s.r.o. | Slovenská republika | [web](https://www.vcom.sk) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000047 | ecosio InterCom GmbH | Nemecko | [web](https://www.ecosio.com) | bez dát | nenájdené (HTTP 403) | web nedostupný |
| EFSK000048 | Odoo SA | Belgicko | [web](https://www.odoo.com) | bez dát | nenájdené (HTTP 404) | [odkaz](https://www.odoo.com/page/docs), [odkaz](https://www.odoo.com/page/developers-on-demand) |
| EFSK000049 | Arratech AB | Švédsko | [web](https://www.arratech.com) | bez dát | nenájdené (HTTP 404) | [odkaz](https://docs.arratech.com/api), [odkaz](https://docs.arratech.com/h/arratech-connect-capability-brief), [odkaz](https://www.arratech.com/software-vendors) |
| EFSK000050 | MAROSA VAT SL | Španielsko | [web](https://marosavat.com/) | bez dát | nenájdené (HTTP 404) | [odkaz](https://marosavat.com/partners), [odkaz](https://developers.marosavat.com/reference/1) |
| EFSK000051 | Amazon Web Services EMEA SARL | Luxembursko | [web](https://www.aws.eu/) | bez dát | nenájdené (HTTP 404) | [odkaz](https://aws.amazon.com/developer/tools/), [odkaz](https://aws.amazon.com/developer/language/net/), [odkaz](https://aws.amazon.com/developer/language/python/) |
| EFSK000052 | Melasoft GmbH | Nemecko | [web](https://www.melasoft.com) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000053 | Seyfor Slovensko, a.s. | Slovenská republika | [web](https://www.seyfor.sk) | bez dát | nenájdené (HTTP 200) | — |
| EFSK000054 | E-Works s.r.o. | Slovenská republika | [web](https://www.postar-cloud.sk) | bez dát | nenájdené (HTTP 404) | [odkaz](https://www.postar-cloud.sk/api-dokumentacia.html) |
| EFSK000055 | Routty NV | Belgicko | [web](https://www.routty.io) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000056 | RTC Technology Limited | Írsko | [web](https://rtcsuite.com/) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000057 | Eaglessoft BV | Belgicko | [web](https://www.eaglessoft.com) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000058 | Inexchange ApS | Dánsko | [web](https://inexchange.com/) | bez dát | nenájdené (HTTP 404) | [odkaz](https://inexchange.com/en/solutions/partner-api), [odkaz](https://documentation.maventa.com/integration-guide/getting-started), [odkaz](https://mysupply.dk/en/support/support/) |
| EFSK000059 | All for One Poland sp. z o.o. | Poľsko | [web](https://www.all-for-one.pl/pl/) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000060 | Codebase, s.r.o. | Slovenská republika | [web](https://www.digitalnapostarka.sk) | bez dát | nenájdené (HTTP 404) | [odkaz](https://api.digitalnapostarka.sk/docs#/) |
| EFSK000061 | INPOSIA Solutions GmbH | Nemecko | [web](https://www.avalara.com) | bez dát | nenájdené (HTTP 404) | [odkaz](https://www.avalara.com/us/en/products/integrations/avalara-api.html), [odkaz](https://www.avalara.com/us/en/partners/partners/preferred-developer-partners.html), [odkaz](https://developer.avalara.com/) |
| EFSK000062 | TP SOFT, s.r.o. | Slovenská republika | [web](https://www.tpsoft.sk) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000063 | Unimaze ehf., organizačná zložka | Slovenská republika | [web](https://www.unimaze.com) | bez dát | nenájdené (HTTP 308) | [odkaz](https://www.unimaze.com/for-developers/developer-information/), [odkaz](https://www.unimaze.com/for-developers/developer-tools/), [odkaz](https://developer.unimaze.com/) |
| EFSK000064 | Testament, s. r. o. | Slovenská republika | [web](https://orderos.sk/) | bez dát | nenájdené (HTTP 404) | [odkaz](https://orderos.sk/api/) |
| EFSK000065 | Numiron s. r. o. | Slovenská republika | [web](https://www.numiron.sk) | bez dát | nenájdené (HTTP 404) | [odkaz](https://numiron.sk/e-faktura-cez-api/) |
| EFSK000066 | compacer GmbH | Nemecko | [web](https://www.compacer.com) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000067 | Montova BV | Belgicko | [web](https://www.montova.com) | bez dát | nenájdené (HTTP 404) | [odkaz](https://www.montova.com/solutions/api-integration) |
| EFSK000068 | KPMG Advisory SRL | Rumunsko | [web](https://www.kpmg.ro) | bez dát | nenájdené (HTTP 200) | [odkaz](https://kpmg.com/content/dam/kpmgsites/ro/pdf/docs/general-privacy-note.pdf) |
| EFSK000069 | Infinite Sp. z.o.o. | Poľsko | [web](https://infinite.pl/) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000070 | NTT DATA Business Solutions AG | Nemecko | [web](https://www.nttdata-solutions.com) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000071 | Porsche Informatik Gesellschaft m.b.H. | Rakúsko | [web](https://www.porscheinformatik.com/) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000072 | OSTV s.r.o. | Slovenská republika | [web](https://ipostar.app/) | bez dát | nenájdené (HTTP 404) | [odkaz](https://ipostar.app/vyvojari) |
| EFSK000073 | NASIT, s.r.o. | Slovenská republika | [web](https://www.nasit.sk/) | bez dát | nenájdené (HTTP 404) | [odkaz](https://faktura.nasit.sk/cennik#api), [odkaz](https://faktura.nasit.sk/pre-vyvojarov) |
| EFSK000074 | SystemLink s.r.o. | Slovenská republika | [web](https://fakturobot.sk) | bez dát | nenájdené (HTTP 403) | [odkaz](https://fakturobot.sk/dokumentacia-api) |
| EFSK000075 | Tickstar AB | Švédsko | [web](https://www.tickstar.com/) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000076 | Basware Oy | Fínsko | [web](https://www.basware.com/en/) | bez dát | nenájdené (HTTP 404) | [odkaz](https://developer.basware.com/en/) |
| EFSK000077 | TRANSPAREX, a.s. | Slovenská republika | [web](https://www.billex.sk/) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000078 | Carlavia Technologies s.r.o. | Slovenská republika | [web](https://carlavia.com/) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000079 | Retarus GmbH | Nemecko | [web](https://www.retarus.com/) | bez dát | nenájdené (HTTP 404) | [odkaz](https://www.retarus.com/products/cloud-fax/native-api-gateways/), [odkaz](https://www.retarus.com/products/transactional-email/native-api-gateways/), [odkaz](https://www.retarus.com/products/enterprise-sms/native-api-gateways/) |
| EFSK000080 | upiqu s.r.o. | Slovenská republika | [web](https://www.upiqu.com) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000081 | CEGEDIM | Francúzsko | [web](https://www.cegedim.com) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000082 | Fynamics Techno Solutions B.V. | Holandsko | [web](https://www.fynamics.tech/) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000083 | GENERIX GROUP | Francúzsko | [web](https://www.generixgroup.com) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000084 | SEEBURGER AG | Nemecko | [web](https://www.seeburger.de) | bez dát | nenájdené (HTTP 404) | [odkaz](https://www.seeburger.com/de/integrationsplattform/business-integration-suite/api), [odkaz](https://www.seeburger.com/de/loesungen/cloud-services-ueberblick/cloud-integration-services-for-api), [odkaz](https://www.seeburger.com/resources/all-resources/data-sheets/the-api-capability-of-the-seeburger-bis-platform) |
| EFSK000085 | Cacciatore SR s.r.o. | Slovenská republika | [web](https://www.cacciatore.sk/) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000086 | Descartes System (Belgium) NV | Belgicko | [web](https://www.descartes.com) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000087 | Advintek OÜ | Estónsko | [web](https://advintek.eu) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000088 | Open Text Coöperatief U.A | Holandsko | [web](https://www.opentext.com/) | bez dát | nenájdené (HTTP 490) | web nedostupný |
| EFSK000089 | AMCEF s.r.o. | Slovenská republika | [web](https://www.modulario.com) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000090 | Redque s.r.o. | Česká republika | [web](https://www.redque.cz) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000091 | Webware Internet Solutions GmbH | Nemecko | [web](https://www.webware24.de) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000092 | Planmee s.r.o. | Slovenská republika | [web](https://www.planmee.com/sk) | bez dát | nenájdené (HTTP 404) | [odkaz](https://www.planmee.com/sk/solutions/project-developers), [odkaz](https://docs.planmee.com/) |
| EFSK000093 | Tieto Finland Oy | Fínsko | [web](https://www.tieto.com/fi/) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000094 | A-Cube S.r.l. | Taliansko | [web](https://acubeapi.com) | bez dát | nenájdené (HTTP 308) | web nedostupný |
| EFSK000095 | EDISS NETWORK s.r.o. | Česká republika | [web](https://www.ediss.cz/) | bez dát | nenájdené (HTTP 200) | — |
| EFSK000096 | GEP Finland Oy | Fínsko | [web](https://www.gep.com/software/e-invoicing) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000097 | Deutsche Telekom MMS GmbH | Nemecko | [web](https://www.telekom-mms.com) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000098 | LevelOne s.r.o. | Slovenská republika | [web](https://levelone.sk/) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000099 | APRO Software Solutions B.V. | Holandsko | [web](https://www.apro.nl) | bez dát | nenájdené (HTTP 200) | — |
| EFSK000100 | INTERNATIONAL COMMUNICATIONS DATA NETWORKS I C D International | Francúzsko | [web](https://www.icdint.fr) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000101 | PROSIMSI s.r.o. | Slovenská republika | [web](https://prosimsi.sk/) | bez dát | nenájdené (HTTP 404) | [odkaz](https://prosimsi.sk/blog/preco-po-ukonceni-spoluprace-treba-okamzite-zmenit-vsetky-pristupy-k-webu) |
| EFSK000102 | Invopop SL | Španielsko | [web](https://www.invopop.com) | bez dát | nenájdené (HTTP 404) | [odkaz](https://invopop.com/developers), [odkaz](https://docs.invopop.com), [odkaz](https://docs.invopop.com/) |
| EFSK000103 | ecell s.r.o. | Slovenská republika | [web](https://dorucenka.sk/) | bez dát | nenájdené (HTTP 404) | — |
| EFSK000104 | RH IT Solution, s.r.o. | Česká republika | [web](https://rh-it-solution.cz/) | bez dát | nenájdené (HTTP 404) | — |
