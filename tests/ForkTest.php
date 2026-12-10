<?php

declare(strict_types = 1);

namespace PauloAK\NfseNacional\Tests;

use NFePHP\Common\Certificate;
use PauloAK\NfseNacional\Dps;
use PauloAK\NfseNacional\RestCurl;
use PauloAK\NfseNacional\Tools;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use stdClass;

/**
 * Diferenças deste fork em relação ao pacote da Quantum.
 */
final class ForkTest extends TestCase
{
    /** O aviso interrompe a emissão em frameworks que o convertem em exceção, então precisa poder ser desligado. */
    #[Test]
    public function oAvisoDeIbsCbsPodeSerDesligado(): void
    {
        $avisos = [];
        set_error_handler(static function (int $tipo, string $mensagem) use (&$avisos): bool {
            $avisos[] = $mensagem;

            return true;
        }, E_USER_WARNING);

        try {
            $dps = new Dps($this->dps('2027-01-02'));
            $dps->render();
            $this->assertCount(1, $avisos);

            $dps->setAvisoIbsCbs(false);
            $dps->render();
            $this->assertCount(1, $avisos);
        } finally {
            restore_error_handler();
        }
    }

    /** Sem resposta, a nota pode ter sido emitida: quem chama precisa seguir para a consulta em vez de receber um TypeError. */
    #[Test]
    public function falhaDeConexaoDevolveNull(): void
    {
        $tools = new class(json_encode(['tpamb' => 2]), $this->certificado()) extends Tools {
            public function saveTemporarilyKeyFiles()
            {
                // O certificado de teste não tem o OID do CNPJ, e http não usa certificado.
            }
        };
        $tools->setConnectionTimeout(1);
        $tools->setTimeout(1);
        foreach (['urls', 'nationalUrls'] as $propriedade) {
            $urls = new ReflectionProperty(RestCurl::class, $propriedade);
            $urls->setValue($tools, array_map(static fn () => 'http://127.0.0.1:1', $urls->getValue($tools)));
        }

        $this->assertNull($tools->consultarDpsChave('1'));
        $this->assertNull($tools->enviaDps((new Dps($this->dps()))->render()));
        $this->assertNotSame(0, $tools->soaperror_code);
    }

    #[Test]
    public function oEComercialSaiEscapadoUmaVezSo(): void
    {
        $std = $this->dps();
        $std->infDPS->toma = (object) ['CPF' => '12345678909', 'xNome' => 'Silva & Filhos', 'end' => (object) ['xLgr' => 'Rua A &amp; B', 'nro' => '1', 'xBairro' => 'Centro', 'endNac' => (object) ['cMun' => '4311403', 'CEP' => '95900000']]];
        $dps = new Dps($std);
        $xml = $dps->render($std);

        $this->assertStringContainsString('<xNome>Silva &amp; Filhos</xNome>', $xml);
        $this->assertStringContainsString('<xLgr>Rua A &amp; B</xLgr>', $xml);
    }

    private function dps(string $competencia = '2026-09-15'): stdClass
    {
        return json_decode(json_encode(['infDPS' => [
            'tpAmb' => 2, 'dhEmi' => $competencia . 'T12:00:00-03:00', 'verAplic' => '1', 'serie' => 1, 'nDPS' => 1,
            'dCompet' => $competencia, 'tpEmit' => 1, 'cLocEmi' => '4311403',
            'prest' => ['CNPJ' => '12345678000195', 'regTrib' => ['opSimpNac' => 3, 'regApTribSN' => 1, 'regEspTrib' => 0]],
            'serv' => ['locPrest' => ['cLocPrestacao' => '4311403'], 'cServ' => ['cTribNac' => '010501', 'xDescServ' => 'Licença', 'cNBS' => '111032200']],
            'valores' => ['vServPrest' => ['vServ' => '10.00'], 'trib' => ['tribMun' => ['tribISSQN' => 1, 'tpRetISSQN' => 1], 'totTrib' => ['pTotTribSN' => '6.00']]],
        ]]));
    }

    private function certificado(): Certificate
    {
        $chave = openssl_pkey_new(['private_key_bits' => 2048]);
        $csr   = openssl_csr_new(['commonName' => 'TESTE:12345678000195'], $chave);
        $cert  = openssl_csr_sign($csr, null, $chave, 1);
        openssl_pkcs12_export($cert, $pfx, $chave, 'teste');

        return Certificate::readPfx($pfx, 'teste');
    }
}
