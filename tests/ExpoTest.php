<?php

namespace ExpoSDK\Tests;

use ExpoSDK\Exceptions\ExpoException;
use ExpoSDK\Exceptions\InvalidTokensException;
use ExpoSDK\Exceptions\UnsupportedDriverException;
use ExpoSDK\Expo;
use ExpoSDK\ExpoMessage;
use ExpoSDK\File;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class ExpoTest extends TestCase
{
    private $path = __DIR__ . '/storage/expo.json';
    private $file = null;

    /** @var string[] Tokens received by the handlers under test */
    public static $unregistered = [];

    protected function setUp(): void
    {
        $this->file = new File($this->path);
    }

    protected function tearDown(): void
    {
        $this->file->empty();
    }

    /** @test */
    public function expo_instantiates()
    {
        $expo = Expo::driver('file', [
            'path' => $this->path,
        ]);

        $this->assertInstanceOf(Expo::class, $expo);

        return $expo;
    }

    /** @test */
    public function only_accepts_supported_drivers()
    {
        $this->expectException(UnsupportedDriverException::class);

        Expo::driver('foo');
    }

    /**
     * @test
     * @depends expo_instantiates
     */
    public function can_identify_valid_expo_tokens(Expo $expo)
    {
        $result = $expo->isExpoPushToken('foo');
        $this->assertFalse($result);

        $result = $expo->isExpoPushToken('ExpoPushToken[');
        $this->assertFalse($result);

        $result = $expo->isExpoPushToken('ExponentPushToken[');
        $this->assertFalse($result);

        $result = $expo->isExpoPushToken('ExpoPushToken[aaaabbbbccccdddd]');
        $this->assertTrue($result);

        $result = $expo->isExpoPushToken('ExponentPushToken[aaaabbbbccccdddd]');
        $this->assertTrue($result);
    }

    /**
     * @test
     * @depends expo_instantiates
     */
    public function expo_filters_non_valid_tokens(Expo $expo)
    {
        $valid = 'ExponentPushToken[yyy-yyy-yyy]';
        $invalid = 'InvalidToken[xxx-xxx-xxx]';
        $expo->to([$valid, $invalid]);

        $this->assertSame(
            [$valid],
            $expo->getRecipients()
        );
    }

    /**
     * @test
     * @depends expo_instantiates
     */
    public function methods_return_expo_instance(Expo $expo)
    {
        $expo = $expo->send(new ExpoMessage());
        $this->assertInstanceOf(Expo::class, $expo);

        $expo = $expo->setAccessToken('access-token');
        $this->assertInstanceOf(Expo::class, $expo);
    }

    /**
     * @test
     * @depends expo_instantiates
     */
    public function can_set_message_recipients(Expo $expo)
    {
        $token = 'ExponentPushToken[xxx-xxx-xxx]';
        $expo->to($token);
        $this->assertSame([$token], $expo->getRecipients());

        $tokens = ['ExponentPushToken[xxx-xxx-xxx]', 'ExponentPushToken[yyy-yyy-yyy]'];
        $expo->to($tokens);
        $this->assertSame($tokens, $expo->getRecipients());
    }

    /**
     * @test
     * @depends expo_instantiates
     */
    public function expo_throws_exception_for_invalid_recipients(Expo $expo)
    {
        $tokens = null;
        $this->expectException(InvalidTokensException::class);
        $expo->to($tokens);

        $tokens = ['invalid-token', 'another-fake-token'];
        $this->expectExceptionMessage('No valid expo tokens supplied.');
        $expo->to($tokens);
    }

    /**
     * @test
     * @depends expo_instantiates
     */
    public function throws_exception_with_no_valid_tokens(Expo $expo)
    {
        $valid = 'invalid-token[yyy-yyy-yyy]';
        $invalid = 'another-invalid-token[xxx-xxx-xxx]';

        $this->expectExceptionMessage(
            'No valid expo tokens provided.'
        );

        $expo->to([$valid, $invalid]);
    }

    /** @test */
    public function an_expo_message_can_be_built()
    {
        $message = (new ExpoMessage())
            ->setTitle('Test title')
            ->setBody('Test message body')
            ->setPriority('default')
            ->playSound();

        $expected = [
            "title" => "Test title",
            "body" => "Test message body",
            "priority" => "default",
            "sound" => "default",
            "mutableContent" => false,
            "contentAvailable" => false,
        ];

        $this->assertSame($expected, $message->toArray());
    }

    /**
     * @test
     * @depends expo_instantiates
     */
    public function to_channel_method_sets_recipients(Expo $expo)
    {
        $token = 'ExponentPushToken[xxx-xxx-xxx]';
        $channel = 'default';
        $expo->subscribe($channel, $token);
        $expo->toChannel($channel);

        $this->assertSame(
            [$token],
            $expo->getRecipients($channel)
        );
    }

    /**
     * @test
     * @depends expo_instantiates
     */
    public function can_determine_if_a_channel_has_subscriptions(Expo $expo)
    {
        $token = 'ExponentPushToken[xxx-xxx-xxx]';
        $channel = 'default';
        $expo->subscribe($channel, $token);

        $hasSubscriptions = $expo->hasSubscriptions($channel);
        $this->assertTrue($hasSubscriptions);

        $expo->unsubscribe($channel, $token);

        $hasSubscriptions = $expo->hasSubscriptions($channel);
        $this->assertFalse($hasSubscriptions);
    }

    /** @test */
    public function throws_exception_checking_subscriptions_without_driver()
    {
        $expo = new Expo();
        $message = 'You must provide a driver to interact with subscriptions.';

        $this->expectExceptionMessage($message);
        $expo->hasSubscriptions('default', []);
    }

    /** @test */
    public function throws_exception_retrieving_subscriptions_without_driver()
    {
        $expo = new Expo();
        $message = 'You must provide a driver to interact with subscriptions.';

        $this->expectExceptionMessage($message);
        $expo->getSubscriptions('default', []);
    }

    /** @test */
    public function throws_exception_subscribing_token_without_driver()
    {
        $expo = new Expo();
        $message = 'You must provide a driver to interact with subscriptions.';

        $this->expectExceptionMessage($message);
        $expo->subscribe('default', []);
    }

    /** @test */
    public function throws_exception_unsubscribing_token_without_driver()
    {
        $expo = new Expo();
        $message = 'You must provide a driver to interact with subscriptions.';

        $this->expectExceptionMessage($message);
        $expo->unsubscribe('default', []);
    }

    /** @test */
    public function throws_exception_when_push_called_with_no_messages()
    {
        $expo = new Expo();

        $this->expectExceptionMessage('You must have at least one message to push');

        $expo->push();
    }

    /** @test */
    public function converts_arrays_to_expo_messages()
    {
        $messages = [
            [
                "to" => ['ExponentPushToken[valid-token]'],
                "data" => ['foo' => 'bar'],
                "ttl" => 10,
                "expiration" => 10,
                "priority" => "default",
                "subtitle" => "Subtitle",
                "badge" => 0,
                "channelId" => "default",
                "categoryId" => "category-id",
                "mutableContent" => true,
                "contentAvailable" => true,
            ],
            (new ExpoMessage())->setData(['foo' => 'bar'])
                ->setTtl(10)
                ->setTo(['ExponentPushToken[valid-token]', 'invalid-token]'])
                ->setExpiration(10)
                ->setPriority('default')
                ->setSubtitle('Subtitle')
                ->setBadge(0)
                ->setChannelId('default')
                ->setCategoryId('category-id')
                ->setMutableContent(true),
        ];

        $expoMessages = (new Expo())->send($messages)->getMessages();

        foreach ($expoMessages as $message) {
            if (! $message instanceof ExpoMessage) {
                $this->throwException(new \TypeError('Could not create message from array of data'));
            }
        }

        $messages[1] = $messages[1]->toArray();

        $expectedMessages = array_map(function ($message) {
            return $message->toArray();
        }, $expoMessages);

        $this->assertEquals($expectedMessages, $messages);
    }

    /** @test */
    public function throws_exception_if_any_message_does_not_have_recpients()
    {
        $message1 = (new ExpoMessage())
            ->setTitle('Title')
            ->setBody('Message body')
            ->setData(['foo' => 'bar'])
            ->setChannelId('default');

        $message2 = [
            'title' => 'Title',
            'body' => 'Message body',
            'to' => 'ExponentPushToken[xxxxxx]',
        ];

        $this->expectExceptionMessage('A message must have at least one recipient to send');

        (new Expo())->send([$message1, $message2])->push();
    }

    /** @test */
    public function throws_exception_passing_assoc_array_to_send_method()
    {
        $this->expectExceptionMessage(
            'You can only send an ExpoMessage instance or an array of messages'
        );

        (new Expo())->send(['title' => 'Title']);
    }

    /** @test */
    public function can_register_callback_for_unregistered_tokens()
    {
        $expo = new Expo();

        $expo::addDevicesNotRegisteredHandler(function ($tokens) {
            //
        });

        $this->assertTrue($expo::hasMacro('devicesNotRegistered'));
    }

    /** @test */
    public function can_reset_the_instance_message_and_recipients()
    {
        $token = 'ExpoPushToken[xxxxxx]';
        $message = new ExpoMessage(['title' => 'Title']);
        $expo = (new Expo())->send($message)->to($token);

        $this->assertNotEmpty($expo->getRecipients());
        $this->assertNotEmpty($expo->getMessages());

        $expo->reset();

        $this->assertEmpty($expo->getRecipients());
        $this->assertEmpty($expo->getMessages());
    }

    /** @test */
    public function can_push_messages_to_expo_tokens()
    {
        $data = [
            [
                "id" => "xxx-xxxx-xxxxx-xxxx",
                "status" => "ok",
            ],
        ];

        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'data' => $data,
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $expo = new Expo(null, [
            'handler' => $handlerStack,
            'http_errors' => false,
        ]);

        $message = new ExpoMessage([
            'title' => 'Title',
            'to' => 'ExpoPushToken[xxxx]',
        ]);

        $response = $expo->send($message)->push();

        $this->assertEquals(200, $response->getStatusCode());
    }

    /**
     * @test
     * @dataProvider unregisteredHandlers
     */
    public function calls_the_devices_not_registered_handler(\Closure $handler)
    {
        self::$unregistered = [];
        Expo::addDevicesNotRegisteredHandler($handler);

        $expo = new Expo(null, [
            'handler' => HandlerStack::create(new MockHandler([
                new Response(200, [], json_encode([
                    'data' => [
                        ['status' => 'ok', 'id' => 'xxx-xxxx-xxxxx-xxxx'],
                        ['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']],
                    ],
                ])),
            ])),
        ]);

        $expo->send(new ExpoMessage(['title' => 'Title']))
            ->to(['ExpoPushToken[good]', 'ExpoPushToken[gone]'])
            ->push();

        $this->assertSame(['ExpoPushToken[gone]'], self::$unregistered);
    }

    public static function unregisteredHandlers(): array
    {
        $handler = new class () {
            public function handle(array $tokens): void
            {
                ExpoTest::$unregistered = $tokens;
            }

            public static function handleStatically(array $tokens): void
            {
                ExpoTest::$unregistered = $tokens;
            }
        };

        return [
            'closure' => [function (array $tokens) {
                ExpoTest::$unregistered = $tokens;
            }],
            'static closure' => [static function (array $tokens) {
                ExpoTest::$unregistered = $tokens;
            }],
            'static arrow function' => [static fn (array $tokens) => ExpoTest::$unregistered = $tokens],
            'method' => [$handler->handle(...)],
            'static method' => [$handler::handleStatically(...)],
        ];
    }

    /** @test */
    public function calls_the_devices_not_registered_handler_for_receipts()
    {
        $error = ['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']];
        $errorWithToken = $error;
        $errorWithToken['details']['expoPushToken'] = 'ExpoPushToken[from-expo]';

        $expo = new Expo(null, [
            'handler' => HandlerStack::create(new MockHandler([
                new Response(200, [], json_encode(['data' => [
                    ['status' => 'ok', 'id' => 'id-1'],
                    ['status' => 'error', 'details' => ['error' => 'MessageTooBig']],
                    ['status' => 'ok', 'id' => 'id-3'],
                ]])),
                new Response(200, [], json_encode(['data' => [
                    'id-3' => $error,
                    'id-1' => ['status' => 'ok'],
                    'id-from-expo' => $errorWithToken,
                    'id-unknown' => $error,
                ]])),
            ])),
        ]);

        $calls = [];
        Expo::addDevicesNotRegisteredHandler(function (array $tokens) use (&$calls) {
            $calls[] = $tokens;
        });

        $ticketTokens = $expo->send(new ExpoMessage(['title' => 'Title']))
            ->to(['ExpoPushToken[one]', 'ExpoPushToken[two]', 'ExpoPushToken[three]'])
            ->push()
            ->getTicketTokens();

        $this->assertSame([
            'id-1' => 'ExpoPushToken[one]',
            'id-3' => 'ExpoPushToken[three]',
        ], $ticketTokens);
        $this->assertSame([], $calls);

        $response = $expo->getReceipts(
            ['id-1', 'id-3', 'id-from-expo', 'id-unknown'],
            $ticketTokens
        );

        $this->assertSame([['ExpoPushToken[three]', 'ExpoPushToken[from-expo]']], $calls);
        $this->assertCount(4, $response->getData());
    }

    /** @test */
    public function a_failed_push_can_be_retried()
    {
        $history = [];
        $handlerStack = HandlerStack::create(new MockHandler([
            new Response(503, [], 'Service unavailable'),
            new Response(200, [], json_encode([
                'data' => [['id' => 'xxx-xxxx-xxxxx-xxxx', 'status' => 'ok']],
            ])),
        ]));
        $handlerStack->push(Middleware::history($history));

        $expo = (new Expo(null, ['handler' => $handlerStack]))
            ->send(new ExpoMessage(['title' => 'Title']))
            ->to('ExpoPushToken[xxxx]');

        try {
            $expo->push();
            $this->fail('The first push should have failed');
        } catch (ExpoException $e) {
            $this->assertSame(503, $e->getCode());
        }

        $this->assertCount(1, $expo->getMessages());
        $this->assertSame(['ExpoPushToken[xxxx]'], $expo->getRecipients());

        $this->assertTrue($expo->push()->ok());

        $this->assertCount(2, $history);
        $this->assertSame(
            (string) $history[0]['request']->getBody(),
            (string) $history[1]['request']->getBody()
        );
        $this->assertEmpty($expo->getMessages());
        $this->assertEmpty($expo->getRecipients());
    }

    /** @test */
    public function can_register_devices_not_registered_handler()
    {
        $token = 'ExpoPushToken[xxxx]';
        $data = [
            [
                "status" => "error",
                "message" => "'{$token}' is not a registered push notification recipient",
                "details" => [
                    "error" => "DeviceNotRegistered",
                ],
            ],
        ];

        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'data' => $data,
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);

        $unregistered = [];
        Expo::addDevicesNotRegisteredHandler(function ($tokens) use ($unregistered) {
            foreach ($tokens as $token) {
                $unregistered[] = $token;
            }
        });

        $expo = new Expo(null, [
            'handler' => $handlerStack,
            'http_errors' => false,
        ]);

        $message = new ExpoMessage([
            'title' => 'Title',
            'to' => $token,
        ]);

        $response = $expo->send($message)->push();

        $this->assertSame(200, $response->getStatusCode());
    }

    /** @test */
    public function throws_exception_without_sending_if_a_message_cannot_be_encoded()
    {
        $history = [];
        $handlerStack = HandlerStack::create(new MockHandler([new Response(200)]));
        $handlerStack->push(Middleware::history($history));

        $expo = (new Expo(null, ['handler' => $handlerStack]))->send(new ExpoMessage([
            'title' => "Invalid UTF-8 \xB1",
            'to' => 'ExpoPushToken[xxxx]',
        ]));

        try {
            $expo->push();
            $this->fail('An ExpoException should have been thrown');
        } catch (ExpoException $e) {
            $this->assertStringContainsString('Malformed UTF-8 characters', $e->getMessage());
        }

        $this->assertCount(0, $history);
    }

    /** @test */
    public function receipt_ids_are_sent_as_a_list_when_invalid_ids_are_removed()
    {
        $history = [];
        $handlerStack = HandlerStack::create(new MockHandler([
            new Response(200, [], '{"data":{}}'),
        ]));
        $handlerStack->push(Middleware::history($history));

        (new Expo(null, ['handler' => $handlerStack]))->getReceipts(['id-1', null, 'id-2']);

        $this->assertSame(
            '{"ids":["id-1","id-2"]}',
            (string) $history[0]['request']->getBody()
        );
    }

    /** @test */
    public function can_retrieve_push_notification_receipts()
    {
        $ticketId = 'xxx-xxxx-xxxxx-xxxx';
        $data = [
            [
                "id" => $ticketId,
                "status" => "ok",
            ],
        ];

        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'data' => $data,
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $expo = new Expo(null, [
            'handler' => $handlerStack,
            'http_errors' => false,
        ]);

        $response = $expo->getReceipts([$ticketId]);

        $this->assertEquals(200, $response->getStatusCode());
    }
}
