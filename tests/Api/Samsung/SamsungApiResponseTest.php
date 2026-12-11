<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Api\Samsung;

use Jolicode\WalletKit\Api\Samsung\SamsungApiResponse;
use PHPUnit\Framework\TestCase;

final class SamsungApiResponseTest extends TestCase
{
    public function testIsSuccessfulFor2xx(): void
    {
        self::assertTrue((new SamsungApiResponse(200, []))->isSuccessful());
        self::assertTrue((new SamsungApiResponse(201, []))->isSuccessful());
    }

    public function testIsNotSuccessfulForNon2xx(): void
    {
        self::assertFalse((new SamsungApiResponse(400, []))->isSuccessful());
        self::assertFalse((new SamsungApiResponse(500, []))->isSuccessful());
        self::assertFalse((new SamsungApiResponse(400, ['resultCode' => '0']))->isSuccessful());
    }

    public function testResultCodeDecidesSuccessOf2xx(): void
    {
        self::assertTrue((new SamsungApiResponse(200, ['resultCode' => '0', 'resultMessage' => 'SUCCESS']))->isSuccessful());
        self::assertTrue((new SamsungApiResponse(200, ['resultCode' => 0]))->isSuccessful());
        self::assertFalse((new SamsungApiResponse(200, ['resultCode' => '4001']))->isSuccessful());
    }

    public function testAccessors(): void
    {
        $response = new SamsungApiResponse(200, ['cardId' => '3hdpejr6qi380', 'resultCode' => '0', 'resultMessage' => 'SUCCESS']);

        self::assertSame('3hdpejr6qi380', $response->getCardId());
        self::assertSame('0', $response->getResultCode());
        self::assertSame('SUCCESS', $response->getResultMessage());

        $response = new SamsungApiResponse(200, []);
        self::assertNull($response->getCardId());
        self::assertNull($response->getResultCode());
        self::assertNull($response->getResultMessage());
    }

    public function testGetStatusCode(): void
    {
        self::assertSame(201, (new SamsungApiResponse(201, []))->getStatusCode());
    }

    public function testGetData(): void
    {
        $data = ['cardId' => 'test'];
        self::assertSame($data, (new SamsungApiResponse(200, $data))->getData());
    }
}
