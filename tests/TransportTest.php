<?php

declare(strict_types=1);

namespace Whisperr\Tests;

use PHPUnit\Framework\TestCase;
use Whisperr\Whisperr;

final class TransportTest extends TestCase
{
    private function transport(): CapturingTransport
    {
        return new CapturingTransport('https://api.whisperr.net/', 'wrk_test', 10.0, fn ($m) => null);
    }

    public function testBatchWireShape(): void
    {
        $t = $this->transport();
        $result = $t->sendBatch([[
            'external_user_id' => 'u1',
            'event_type' => 'x',
            'occurred_at' => '2026-01-01T00:00:00.000Z',
            'properties' => ['a' => 1],
            'context' => ['k' => 'v'],
            'message_id' => 'mid1',
        ]]);

        $this->assertSame('ok', $result);
        $this->assertSame('/v1/events/batch', $t->captured['path']);
        $event = $t->captured['body']['events'][0];
        $this->assertSame('u1', $event['external_user_id']);
        $this->assertSame('mid1', $event['context']['$message_id']);
        $this->assertSame('v', $event['context']['k']);
    }

    public function testIdentifyChannelMapping(): void
    {
        $t = $this->transport();
        $t->sendIdentify([
            'external_user_id' => 'u1',
            'traits' => ['plan' => 'pro'],
            'channels' => [['type' => 'email', 'address' => 'a@b.com', 'opted_in' => true]],
        ]);

        $this->assertSame('/v1/identify', $t->captured['path']);
        $this->assertSame(
            [['channel' => 'email', 'address' => 'a@b.com', 'opted_in' => true]],
            $t->captured['body']['channels'],
        );
    }

    public function testIdentifyAcceptsWireShapedExplicitChannels(): void
    {
        $t = $this->transport();
        $t->sendIdentify([
            'external_user_id' => 'u1',
            'channels' => [['channel' => 'sms', 'address' => '+15551234567', 'verified' => true]],
        ]);

        $this->assertSame(
            [['channel' => 'sms', 'address' => '+15551234567', 'verified' => true]],
            $t->captured['body']['channels'],
        );
    }

    /** @dataProvider consentCases */
    public function testIdentifyConsentOnTheWire(array $params, array $expected): void
    {
        $t = $this->transport();
        $client = new Whisperr(['api_key' => 'wrk_test', 'transport' => $t]);
        $client->identify('u1', $params);
        $client->flush();

        $this->assertSame([$expected], $t->captured['body']['channels']);
    }

    /** @return array<string,array{array<string,mixed>,array<string,mixed>}> */
    public static function consentCases(): array
    {
        $phone = '+15551234567';
        $sms = ['channel' => 'sms', 'address' => $phone];
        $email = ['channel' => 'email', 'address' => 'a@b.com', 'opted_in' => true];
        $push = ['channel' => 'push', 'address' => 'tok', 'opted_in' => true];

        return [
            'phone shortcut' => [['phone' => $phone], $sms],
            'sms by type, no consent' => [['channels' => [['type' => 'sms', 'address' => $phone]]], $sms],
            'sms by channel, no consent' => [['channels' => [$sms]], $sms],
            'sms, null consent' => [['channels' => [$sms + ['opted_in' => null]]], $sms],
            'sms, name the server normalizes' => [
                ['channels' => [['type' => ' SMS ', 'address' => $phone]]],
                ['channel' => ' SMS ', 'address' => $phone],
            ],
            'sms, form feed' => [
                ['channels' => [['type' => "sms\f", 'address' => $phone]]],
                ['channel' => "sms\f", 'address' => $phone],
            ],
            'sms, no-break space' => [
                ['channels' => [['channel' => "\u{00a0}sms", 'address' => $phone]]],
                ['channel' => "\u{00a0}sms", 'address' => $phone],
            ],
            'sms, explicit true' => [['channels' => [$sms + ['opted_in' => true]]], $sms + ['opted_in' => true]],
            'sms, explicit false' => [['channels' => [$sms + ['opted_in' => false]]], $sms + ['opted_in' => false]],
            'email shortcut' => [['email' => 'a@b.com'], $email],
            'email, no consent' => [['channels' => [['type' => 'email', 'address' => 'a@b.com']]], $email],
            'push shortcut' => [['push_token' => 'tok'], $push],
            'push, no consent' => [['channels' => [['type' => 'push', 'address' => 'tok']]], $push],
        ];
    }

    public function testEnumChannelConsentOnTheWire(): void
    {
        if (PHP_VERSION_ID < 80100) {
            $this->markTestSkipped('enums need PHP 8.1');
        }
        $t = $this->transport();
        $t->sendIdentify(['external_user_id' => 'u1', 'channels' => [
            ['type' => ChannelEnum::Sms, 'address' => '+15551234567'],
            ['type' => ChannelEnum::Sms, 'address' => '+15551234567', 'opted_in' => false],
            ['type' => ChannelEnum::Email, 'address' => 'a@b.com'],
        ]]);

        $this->assertSame([
            ['channel' => 'sms', 'address' => '+15551234567'],
            ['channel' => 'sms', 'address' => '+15551234567', 'opted_in' => false],
            ['channel' => 'email', 'address' => 'a@b.com', 'opted_in' => true],
        ], json_decode(json_encode($t->captured['body']['channels']), true));
    }

    public function testEmptyBatchShortCircuits(): void
    {
        $t = $this->transport();
        $this->assertSame('ok', $t->sendBatch([]));
        $this->assertSame([], $t->captured); // post() never reached
    }
}
