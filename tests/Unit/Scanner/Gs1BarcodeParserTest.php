<?php

declare(strict_types=1);

use App\Services\Scanner\Gs1BarcodeParser;

it('parses parenthesized GS1 DataMatrix codes with GTIN, expiry, lot and serial', function (): void {
    $parser = new Gs1BarcodeParser;

    $result = $parser->parse('(01)07501234567893(17)280630(10)LOT-A1(21)SER99');

    expect($result->isGs1)->toBeTrue()
        ->and($result->gtin)->toBe('07501234567893')
        ->and($result->rawExpiry)->toBe('280630')
        ->and($result->expiryDate?->toDateString())->toBe('2028-06-30')
        ->and($result->lot)->toBe('LOT-A1')
        ->and($result->serial)->toBe('SER99')
        ->and($result->ais)->toMatchArray([
            '01' => '07501234567893',
            '17' => '280630',
            '10' => 'LOT-A1',
            '21' => 'SER99',
        ]);
});

it('parses raw FNC1 GS1 strings with symbology identifier and DD=00 end-of-month rule', function (): void {
    $parser = new Gs1BarcodeParser;
    $raw = "]d201075012345678931729020010LOT-X9\x1D21SER-77";

    $result = $parser->parse($raw);

    expect($result->isGs1)->toBeTrue()
        ->and($result->gtin)->toBe('07501234567893')
        ->and($result->expiryDate?->toDateString())->toBe('2029-02-28')
        ->and($result->lot)->toBe('LOT-X9')
        ->and($result->serial)->toBe('SER-77');
});

it('normalizes commercial EAN-13 to 14-digit GTIN and ignores clinical prefixes as GS1', function (): void {
    $parser = new Gs1BarcodeParser;

    expect($parser->parse('7501234567893')->isGs1)->toBeFalse()
        ->and($parser->extractCommercialGtin('7501234567893'))->toBe('07501234567893')
        ->and($parser->parse('PAC-15')->isGs1)->toBeFalse()
        ->and($parser->parse('LAB-9001')->isGs1)->toBeFalse();
});
