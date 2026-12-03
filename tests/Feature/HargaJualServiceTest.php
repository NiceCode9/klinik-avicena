<?php

use App\Services\Apotek\HargaJualService;

test('bagi membulatkan setengah sen ke atas', function () {
    $harga = new HargaJualService;

    expect($harga->bagi('0.01', '2'))->toBe('0.01')
        ->and($harga->bagi('0.03', '4'))->toBe('0.01')
        ->and($harga->bagi('1.00', '3'))->toBe('0.33');
});
