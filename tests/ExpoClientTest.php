<?php

use ExpoSDK\Exceptions\ExpoException;
use ExpoSDK\ExpoClient;
use ExpoSDK\ExpoMessage;
use ExpoSDK\ExpoResponse;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class ExpoClientTest extends TestCase
{
    /** @test */
    public function can_send_push_notifications()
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
        $client = new ExpoClient([
            'handler' => $handlerStack,
            'http_errors' => false,
        ]);
        $client->setAccessToken('secret');

        $message = (new ExpoMessage([
            'title' => 'Title',
            'to' => 'ExpoPushToken[xxxx]',
        ]))->toArray();

        $response = $client->sendPushNotifications([$message]);

        $this->assertInstanceOf(
            ExpoResponse::class,
            $response
        );
    }

    /** @test */
    public function throws_exception_if_receipt_count_doesnt_match_ticket_count()
    {
        $data = [
            [
                "id" => "xxx-xxxx-xxxxx-xxxx",
                "status" => "ok",
            ],
            [
                "id" => "yyy-yyyy-yyyyy-yyyy",
                "status" => "ok",
            ],
        ];

        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'data' => $data,
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new ExpoClient([
            'handler' => $handlerStack,
            'http_errors' => false,
        ]);

        $message = (new ExpoMessage([
            'title' => 'Title',
            'to' => 'ExpoPushToken[xxxx]',
        ]))->toArray();

        $this->expectExceptionMessage(
            'Expected Expo to respond with 1 ticket but received 2'
        );

        $client->sendPushNotifications([$message]);
    }

    /** @test */
    public function throws_exception_if_response_status_code_is_not_200()
    {
        $mock = new MockHandler([
            new Response(500),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new ExpoClient([
            'handler' => $handlerStack,
            'http_errors' => false,
        ]);

        $message = (new ExpoMessage([
            'title' => 'Title',
            'to' => 'ExpoPushToken[xxxx]',
        ]))->toArray();

        $this->expectException(ExpoException::class);

        $client->sendPushNotifications([$message]);
    }

    /** @test */
    public function an_access_token_can_be_set()
    {
        $token = 'secret';
        $client = new ExpoClient();
        $client->setAccessToken($token);

        $reflectedClass = new \ReflectionClass($client);
        $reflection = $reflectedClass->getProperty('accessToken');

        $this->assertEquals(
            $token,
            $reflection->getValue($client)
        );
    }

    /** @test */
    public function compresses_request_body_if_too_large()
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
        $client = new ExpoClient([
            'handler' => $handlerStack,
            'http_errors' => false,
        ]);

        $d = [];
        for ($i = 0; $i < 1000; $i++) {
            // make an associative array
            $d[$i.$i] = $i;
        }

        $message = (new ExpoMessage([
            'title' => 'Title',
            'to' => 'ExpoPushToken[xxxx]',
            'data' => $d,
        ]))->toArray();

        $response = $client->sendPushNotifications([$message]);

        $this->assertInstanceOf(ExpoResponse::class, $response);
    }

    /** @test */
    public function throws_exception_if_response_has_errors()
    {
        $data = [
            [
                "code" => 400,
                "message" => 'oops',
            ],
        ];

        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'errors' => $data,
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new ExpoClient([
            'handler' => $handlerStack,
            'http_errors' => false,
        ]);
        $client->setAccessToken('secret');

        $message = (new ExpoMessage([
            'title' => 'Title',
            'to' => 'ExpoPushToken[xxxx]',
        ]))->toArray();

        $this->expectException(ExpoException::class);

        $client->sendPushNotifications([$message]);
    }

    /** @test */
    public function can_retrieve_push_notification_receipts()
    {
        $data = [];
        $ticketId = 'xxxx-xxxx-xxxx';
        $data[$ticketId] = ["status" => "ok"];

        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'data' => $data,
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new ExpoClient([
            'handler' => $handlerStack,
            'http_errors' => false,
        ]);

        $response = $client->getPushNotificationReceipts([$ticketId]);

        $this->assertInstanceOf(ExpoResponse::class, $response);
        $this->assertSame($data, $response->getData());
    }

    /** @test */
    public function throws_exception_if_fails_to_retrieve_receipts()
    {
        $ticketId = 'xxxx-xxxx-xxxx';
        $mock = new MockHandler([
            new Response(400),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new ExpoClient([
            'handler' => $handlerStack,
            'http_errors' => false,
        ]);

        $this->expectException(ExpoException::class);

        $client->getPushNotificationReceipts([$ticketId]);
    }

    /** @test */
    public function throws_exception_with_malformed_receipt_data()
    {
        $ticketId = 'xxxx-xxxx-xxxx';
        $mock = new MockHandler([
            new Response(200, [], json_encode([])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new ExpoClient([
            'handler' => $handlerStack,
            'http_errors' => false,
        ]);

        $this->expectExceptionMessage(
            'Expected Expo to respond with a map from receipt IDs to receipts but received data of another type'
        );

        $client->getPushNotificationReceipts([$ticketId]);
    }

    /**
     * @test
     * @dataProvider unexpectedResponses
     */
    public function throws_expo_exception_for_unexpected_responses(Response $response, string $message, int $code)
    {
        $requests = [
            function (ExpoClient $client) {
                $client->sendPushNotifications([['to' => 'ExpoPushToken[xxxx]']]);
            },
            function (ExpoClient $client) {
                $client->getPushNotificationReceipts(['xxxx-xxxx-xxxx']);
            },
        ];

        foreach ($requests as $request) {
            $response->getBody()->rewind();
            $client = new ExpoClient([
                'handler' => HandlerStack::create(new MockHandler([$response])),
            ]);

            try {
                $request($client);
                $this->fail('An ExpoException should have been thrown');
            } catch (ExpoException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
                $this->assertSame($code, $e->getCode());
            }
        }
    }

    public static function unexpectedResponses(): array
    {
        return [
            'not json' => [new Response(200, [], 'oops'), '200: oops', 200],
            'json scalar' => [new Response(200, [], '"oops"'), '200: "oops"', 200],
            'json scalar with error status' => [new Response(502, [], '"oops"'), '502: "oops"', 502],
            'missing data' => [new Response(200, [], '{}'), 'received data of another type', 0],
            'null data' => [new Response(200, [], '{"data":null}'), 'received data of another type', 0],
            'errors with status 200' => [
                new Response(200, [], '{"errors":[{"code":"SOME_ERROR","message":"oops"}]}'),
                'SOME_ERROR: oops',
                200,
            ],
            'errors with status 400' => [
                new Response(400, [], '{"errors":[{"code":"VALIDATION_ERROR","message":"oops"}]}'),
                'VALIDATION_ERROR: oops',
                400,
            ],
            'error without a code' => [new Response(500, [], '{"errors":[{"message":"oops"}]}'), 'oops', 500],
            'error without a message' => [
                new Response(500, [], '{"errors":[{"code":"SOME_ERROR"}]}'),
                'SOME_ERROR: Unexpected error format from Expo: {"code":"SOME_ERROR"}',
                500,
            ],
            'error as a string' => [
                new Response(500, [], '{"errors":["oops"]}'),
                'Unexpected error format from Expo: "oops"',
                500,
            ],
        ];
    }
}
