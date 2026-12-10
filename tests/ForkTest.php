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
            $dps = new Dps($this->dps());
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
        $this->assertNull($tools->postData('nfse', '{}'));
        $this->assertNotSame(0, $tools->soaperror_code);
    }

    private function dps(): stdClass
    {
        return json_decode(json_encode(['infDPS' => [
            'tpAmb' => 2, 'dhEmi' => '2027-01-02T12:00:00-03:00', 'verAplic' => '1', 'serie' => 1, 'nDPS' => 1,
            'dCompet' => '2027-01-02', 'tpEmit' => 1, 'cLocEmi' => '4311403', 'prest' => ['CNPJ' => '12345678000195'],
            'serv' => ['cServ' => ['cTribNac' => '010501', 'xDescServ' => 'Licença']],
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
