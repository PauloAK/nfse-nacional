<?php

declare(strict_types = 1);

namespace PauloAK\NfseNacional\Tests;

use DOMDocument;
use DOMXPath;
use PauloAK\NfseNacional\Dps;
use PauloAK\NfseNacional\RestCurl;
use PauloAK\NfseNacional\SchemaValidator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use stdClass;

/**
 * Leiaute 1.02: montagem e validação local, sem certificado nem rede.
 */
final class Layout102Test extends TestCase
{
    #[Test]
    public function oDpsNacionalRespeitaAOrdemEValidaNoXsd102(): void
    {
        $this->assertFileExists(SchemaValidator::schemaPath('DPS', '1.02'));

        foreach (['minimo', 'completo', 'sem grupo'] as $cenario) {
            $std                  = $this->stdBase();
            $inf                  = $std->infDPS;
            $inf->IBSCBS->dest    = clone $inf->toma;
            $inf->IBSCBS->indDest = '1';

            if ('completo' === $cenario) {
                $inf->cMotivoEmisTI    = '4';
                $inf->chNFSeRej        = str_repeat('1', 50);
                $gibscbs               = $inf->IBSCBS->valores->trib->gIBSCBS;
                $gibscbs->cCredPres    = '01';
                $gibscbs->gTribRegular = (object) ['CSTReg' => '000', 'cClassTribReg' => '000001'];
                $gibscbs->gDif         = (object) ['pDifUF' => '1.00', 'pDifMun' => '2.00', 'pDifCBS' => '3.00'];
            } elseif ('sem grupo' === $cenario) {
                $inf->finNFSe = $inf->IBSCBS->finNFSe;
                $inf->indDest = $inf->IBSCBS->indDest;
                $inf->dest    = $inf->IBSCBS->dest;
                unset($inf->IBSCBS);
            }

            $xml   = (new Dps($std))->render();
            $xpath = $this->xpath($xml);
            $this->assertSame('1.02', $xpath->document->documentElement->getAttribute('versao'));

            $esperado = ['tpAmb', 'dhEmi', 'verAplic', 'serie', 'nDPS', 'dCompet', 'tpEmit'];

            if ('completo' === $cenario) {
                $esperado[] = 'cMotivoEmisTI';
            }
            $esperado[] = 'finNFSe';

            if ('completo' === $cenario) {
                $esperado[] = 'chNFSeRej';
            }
            array_push($esperado, 'cLocEmi', 'prest', 'toma', 'indDest', 'dest', 'serv', 'valores');

            if ('sem grupo' !== $cenario) {
                $esperado[] = 'IBSCBS';
                $this->assertSame('000', $xpath->evaluate('string(//nfse:IBSCBS/nfse:valores/nfse:trib/nfse:CST)'));
                $this->assertSame('000001', $xpath->evaluate('string(//nfse:IBSCBS/nfse:valores/nfse:trib/nfse:cClassTrib)'));
                $this->assertSame('0', $xpath->evaluate('string(//nfse:IBSCBS/nfse:indFinal)'));
                $this->assertSame('030101', $xpath->evaluate('string(//nfse:IBSCBS/nfse:cIndOp)'));
            }

            $this->assertSame($esperado, $this->filhos($xpath, '//nfse:infDPS/*'), $cenario);
            $this->assertSame(
                ['cTribNac', 'cTribMun', 'cNBS', 'cIntContrib', 'xDescServ'],
                $this->filhos($xpath, '//nfse:cServ/*')
            );
            $this->assertSame('0', $xpath->evaluate('string(//nfse:infDPS/nfse:finNFSe)'));
            $this->assertSame('1', $xpath->evaluate('string(//nfse:infDPS/nfse:indDest)'));
            $this->assertSame('12345678909', $xpath->evaluate('string(//nfse:infDPS/nfse:dest/nfse:CPF)'));
            $this->assertSame(0, $xpath->query('//nfse:IBSCBS/nfse:finNFSe | //nfse:IBSCBS/nfse:indDest | //nfse:IBSCBS/nfse:dest')->length);
            $this->assertSame('completo' === $cenario ? 1 : 0, $xpath->query('//nfse:gIBSCBS')->length);

            if ('completo' === $cenario) {
                $this->assertSame(['cCredPres', 'gTribRegular', 'gDif'], $this->filhos($xpath, '//nfse:gIBSCBS/*'));
            }

            $this->assertSame([], SchemaValidator::errors($xml, 'DPS', '1.02'), $cenario);
        }
    }

    #[Test]
    public function oDpsExteriorComCst410SemCindopValidaNoXsd102(): void
    {
        $this->assertFileExists(SchemaValidator::schemaPath('DPS', '1.02'));
        $std               = $this->stdBase();
        $std->infDPS->toma = (object) [
            'NIF'   => 'NIF-123456',
            'xNome' => 'CLIENTE EXTERIOR',
            'end'   => (object) [
                'endExt' => (object) [
                    'cPais'   => 'PT', 'cEndPost' => '1000-001',
                    'xCidade' => 'Lisboa', 'xEstProvReg' => 'Lisboa',
                ],
                'xLgr' => 'Rua Augusta', 'nro' => '100', 'xBairro' => 'Baixa',
            ],
        ];
        $std->infDPS->serv->comExt = (object) [
            'mdPrestacao' => '1', 'vincPrest' => '0', 'tpMoeda' => '978',
            'mecAFComexP' => '01', 'mecAFComexT' => '01', 'movTempBens' => '1', 'mdic' => '0',
            // Campos antigos não devem aparecer no leiaute 1.02.
            'vServMoeda' => '10.00', 'nDI' => '123456789012', 'nRE' => '123456789012',
        ];
        $std->infDPS->valores->trib->tribMun->tribISSQN   = '3';
        $std->infDPS->valores->trib->tribMun->cPaisResult = 'PT';
        $ibscbs                                           = $std->infDPS->IBSCBS;
        unset($ibscbs->indFinal, $ibscbs->cIndOp);
        $ibscbs->valores->trib->gIBSCBS = (object) ['CST' => '410', 'cClassTrib' => '410004'];

        foreach ([false, true] as $comOpcionais) {
            if ($comOpcionais) {
                $comext              = $std->infDPS->serv->comExt;
                $comext->nFatura     = '123';
                $comext->vFatura     = '10.00';
                $comext->nDUIMP      = '123456789012345';
                $comext->nDUE        = '12345678901234';
                $comext->nContCambio = '456';
            }

            $xml   = (new Dps($std))->render();
            $xpath = $this->xpath($xml);
            $this->assertSame(0, $xpath->query('//nfse:cIndOp | //nfse:indFinal | //nfse:gIBSCBS | //nfse:vServMoeda | //nfse:nDI | //nfse:nRE')->length);
            $this->assertSame('410', $xpath->evaluate('string(//nfse:IBSCBS/nfse:valores/nfse:trib/nfse:CST)'));
            $this->assertSame(
                $comOpcionais
                    ? ['mdPrestacao', 'vincPrest', 'tpMoeda', 'nFatura', 'vFatura', 'mecAFComexP', 'mecAFComexT', 'movTempBens', 'nDUIMP', 'nDUE', 'mdic', 'nContCambio']
                    : ['mdPrestacao', 'vincPrest', 'tpMoeda', 'mecAFComexP', 'mecAFComexT', 'movTempBens', 'mdic'],
                $this->filhos($xpath, '//nfse:comExt/*')
            );
            $this->assertSame([], SchemaValidator::errors($xml, 'DPS', '1.02'));
        }
    }

    #[Test]
    public function oCancelamentoValidaNoXsd102(): void
    {
        $this->assertFileExists(SchemaValidator::schemaPath('pedRegEvento', '1.02'));
        $std = (object) [
            'version'   => '1.02',
            'infPedReg' => (object) [
                'tpAmb'     => '2', 'verAplic' => '1.0', 'dhEvento' => '2026-07-22T10:00:00-03:00',
                'CNPJAutor' => '11222333000181', 'chNFSe' => str_repeat('1', 50),
                'e101101'   => (object) ['cMotivo' => '1', 'xMotivo' => 'Erro na emissao da nota fiscal'],
            ],
        ];
        $xml = (new Dps($std))->renderEvento();

        $this->assertSame('1.02', $this->xpath($xml)->document->documentElement->getAttribute('versao'));
        $this->assertSame([], SchemaValidator::errors($xml, 'pedRegEvento', '1.02'));
    }

    #[Test]
    public function aVersaoSelecionaAsUrlsSefinNosDoisAmbientes(): void
    {
        foreach ([null, '1.01', '1.02'] as $versao) {
            $esperadas = RestCurl::DEFAULT_URLS;

            if ('1.02' === $versao) {
                $esperadas['sefin_producao']    = 'https://sefin.nfse.gov.br/v2';
                $esperadas['sefin_homologacao'] = 'https://sefin.producaorestrita.nfse.gov.br/API/SefinNacional';
            }

            foreach ([1 => 'producao', 2 => 'homologacao'] as $tpamb => $ambiente) {
                // Exercita apenas a configuração e a resolução local das URLs.
                $rest   = (new ReflectionClass(RestCurl::class))->newInstanceWithoutConstructor();
                $config = (object) ['tpamb' => $tpamb];

                if (null !== $versao) {
                    $config->versao = $versao;
                }

                (new ReflectionProperty(RestCurl::class, 'config'))->setValue($rest, $config);
                (new ReflectionMethod(RestCurl::class, 'loadConfigOverrides'))->invoke(
                    $rest,
                    __DIR__ . '/../storage/prefeituras.json',
                    null
                );

                foreach (['urls', 'nationalUrls'] as $propriedade) {
                    $this->assertSame($esperadas, (new ReflectionProperty(RestCurl::class, $propriedade))->getValue($rest));
                }

                foreach ([false, true] as $usarOverride) {
                    foreach ([1 => 'sefin', 2 => 'adn', 3 => 'nfse'] as $origem => $servico) {
                        (new ReflectionMethod(RestCurl::class, 'resolveUrl'))->invoke($rest, $origem, $usarOverride);
                        $this->assertSame(
                            $esperadas[$servico . '_' . $ambiente],
                            (new ReflectionProperty(RestCurl::class, 'url_api'))->getValue($rest)
                        );
                    }
                }
            }
        }
    }

    private function xpath(string $xml): DOMXPath
    {
        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('nfse', 'http://www.sped.fazenda.gov.br/nfse');

        return $xpath;
    }

    private function filhos(DOMXPath $xpath, string $consulta): array
    {
        $filhos = [];

        foreach ($xpath->query($consulta) as $filho) {
            $filhos[] = $filho->localName;
        }

        return $filhos;
    }

    private function stdBase(): stdClass
    {
        return json_decode(json_encode([
            'version' => '1.02',
            'infDPS'  => [
                'tpAmb' => '2', 'dhEmi' => '2026-07-22T10:00:00-03:00', 'verAplic' => '1.0',
                'serie' => '1', 'nDPS' => '1', 'dCompet' => '2026-07-22', 'tpEmit' => '1', 'cLocEmi' => '3170206',
                'prest' => ['CNPJ' => '11222333000181', 'regTrib' => ['opSimpNac' => '1', 'regEspTrib' => '0']],
                'toma'  => [
                    'CPF' => '12345678909', 'xNome' => 'TOMADOR DE EXEMPLO',
                    'end' => [
                        'endNac' => ['cMun' => '3170206', 'CEP' => '38400000'],
                        'xLgr'   => 'RUA DO TOMADOR', 'nro' => '80', 'xBairro' => 'CENTRO',
                    ],
                ],
                'serv' => [
                    'locPrest' => ['cLocPrestacao' => '3170206'],
                    'cServ'    => [
                        'cTribNac'    => '060401', 'cTribMun' => '001', 'cNBS' => '122051200',
                        'cIntContrib' => 'SERV01', 'xDescServ' => 'Servico de exemplo',
                    ],
                ],
                'valores' => [
                    'vServPrest' => ['vServ' => '10.00'],
                    'trib'       => ['tribMun' => ['tribISSQN' => '1', 'tpRetISSQN' => '1'], 'totTrib' => ['indTotTrib' => '0']],
                ],
                'IBSCBS' => [
                    'finNFSe' => '0', 'indFinal' => '0', 'cIndOp' => '030101', 'indDest' => '0',
                    'valores' => ['trib' => ['gIBSCBS' => ['CST' => '000', 'cClassTrib' => '000001']]],
                ],
            ],
        ]));
    }
}
