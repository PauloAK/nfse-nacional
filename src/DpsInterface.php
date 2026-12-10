<?php

declare(strict_types = 1);

namespace PauloAK\NfseNacional;

interface DpsInterface
{
    /**
     * Convert Dps::class data in XML.
     *
     * @return string
     */
    public function render();
}
