<?php

namespace ExpoSDK\Tests;

use ExpoSDK\Exceptions\FileDoesntExistException;
use ExpoSDK\Exceptions\InvalidFileException;
use ExpoSDK\Exceptions\InvalidTokensException;
use ExpoSDK\Exceptions\UnableToWriteFileException;
use ExpoSDK\Expo;
use ExpoSDK\File;
use PHPUnit\Framework\TestCase;

class FileDriverTest extends TestCase
{
    private $path = __DIR__ . '/storage/expo.json';
    private $file;
    private $expo;

    protected function setUp(): void
    {
        $this->file = new File($this->path);
        $this->file->empty();
        $this->expo = Expo::driver(
            'file',
            ['path' => $this->path]
        );
    }

    protected function tearDown(): void
    {
        $this->file->empty();
    }

    /** @test */
    public function file_driver_instantiates()
    {
        $expo = Expo::driver(
            'file',
            ['path' => $this->path]
        );

        $this->assertInstanceOf(Expo::class, $expo);
    }

    /**
     * @test
     * @dataProvider invalidFiles
     */
    public function throws_exception_for_invalid_files(array $config, string $exception)
    {
        $this->expectException($exception);

        Expo::driver('file', $config);
    }

    public static function invalidFiles(): array
    {
        return [
            'no path' => [[], FileDoesntExistException::class],
            'null path' => [['path' => null], FileDoesntExistException::class],
            'empty path' => [['path' => ''], FileDoesntExistException::class],
            'missing file' => [['path' => 'foo.json'], FileDoesntExistException::class],
            'not a json file' => [['path' => __FILE__], InvalidFileException::class],
        ];
    }

    /** @test */
    public function a_channel_stays_a_list_when_a_token_is_subscribed_again()
    {
        $this->expo->subscribe('news', ['token-1', 'token-2']);
        $this->expo->subscribe('news', ['token-1', 'token-3']);

        $this->assertSame('{"news":["token-1","token-2","token-3"]}', file_get_contents($this->path));

        $this->expo->subscribe('news', 'token-4');
        $this->expo->unsubscribe('news', 'token-1');

        $this->assertSame(['token-2', 'token-3', 'token-4'], $this->expo->getSubscriptions('news'));
    }

    /** @test */
    public function repairs_channels_that_were_saved_as_an_object()
    {
        file_put_contents($this->path, '{"news":{"0":"token-1","2":"token-3"}}');

        $this->assertSame(['token-1', 'token-3'], $this->expo->getSubscriptions('news'));

        $this->expo->subscribe('news', 'token-4');

        $this->assertSame('{"news":["token-1","token-3","token-4"]}', file_get_contents($this->path));
    }

    /** @test */
    public function keeps_subscriptions_if_a_token_cannot_be_encoded()
    {
        $this->expo->subscribe('news', 'token-1');

        try {
            $this->expo->subscribe('news', "invalid UTF-8 \xB1");
            $this->fail('An UnableToWriteFileException should have been thrown');
        } catch (UnableToWriteFileException $e) {
            $this->assertStringContainsString('Malformed UTF-8', $e->getMessage());
        }

        $this->assertSame(['token-1'], $this->expo->getSubscriptions('news'));
    }

    /** @test */
    public function keeps_all_subscriptions_when_processes_subscribe_at_the_same_time()
    {
        $script = 'require $argv[1];'
            . '$manager = new ExpoSDK\DriverManager("file", ["path" => $argv[2]]);'
            . 'for ($i = 0; $i < 50; $i++) { $manager->subscribe("news", "token-$argv[3]-$i"); }';

        $processes = [];
        foreach ([1, 2, 3, 4] as $worker) {
            $processes[] = proc_open(
                [PHP_BINARY, '-r', $script, '--', __DIR__ . '/../vendor/autoload.php', $this->path, (string) $worker],
                [],
                $pipes
            );
        }

        foreach ($processes as $process) {
            $this->assertSame(0, proc_close($process));
        }

        $this->assertCount(200, $this->expo->getSubscriptions('news'));
    }

    /** @test */
    public function throws_exception_for_invalid_tokens()
    {
        $channel = 'default';

        $this->expectException(InvalidTokensException::class);
        $tokens = null;
        $this->expo->subscribe($channel, $tokens);

        $this->expectException(InvalidTokensException::class);
        $tokens = new \stdClass();
        $this->expo->subscribe($channel, $tokens);

        $this->expectException(InvalidTokensException::class);
        $tokens = 0;
        $this->expo->subscribe($channel, $tokens);
    }

    /** @test */
    public function can_subscribe_a_single_token_to_a_channel()
    {
        $channel = 'default';
        $token = 'ExpoPushToken[random-token]';

        $this->expo->subscribe($channel, $token);
        $subscriptions = $this->expo->getSubscriptions($channel);

        $this->assertSame([$token], $subscriptions);
    }

    /** @test */
    public function can_subscribe_multiple_tokens_to_a_channel()
    {
        $channel = 'promo';
        $token1 = 'ExpoPushToken[random-token-1]';
        $token2 = 'ExpoPushToken[random-token-2]';

        $this->expo->subscribe($channel, [$token1, $token2]);
        $subscriptions = $this->expo->getSubscriptions($channel);

        $this->assertSame([$token1, $token2], $subscriptions);
    }

    /** @test */
    public function can_retrieve_a_channels_subscriptions()
    {
        $channel = 'default';
        $tokens = [
            'ExpoPushToken[random-token-1]',
            'ExpoPushToken[random-token-2]',
        ];

        $this->expo->subscribe($channel, $tokens);
        $subs = $this->expo->getSubscriptions($channel);

        $this->assertSame($tokens, $subs);
    }

    /** @test */
    public function can_unsubscribe_a_single_token_from_a_channel()
    {
        $channel = 'default';
        $token1 = 'ExpoPushToken[random-token-1]';
        $token2 = 'ExpoPushToken[random-token-2]';

        $this->expo->subscribe($channel, [$token1, $token2]);
        $subs = $this->expo->getSubscriptions($channel);

        $this->assertSame([$token1, $token2], $subs);

        $this->expo->unsubscribe($channel, $token2);
        $subs = $this->expo->getSubscriptions($channel);

        $this->assertSame([$token1], $subs);
    }

    /** @test */
    public function can_unsubscribe_multiple_tokens_from_a_channel()
    {
        $channel = 'default';
        $token1 = 'ExpoPushToken[random-token-1]';
        $token2 = 'ExpoPushToken[random-token-2]';
        $token3 = 'ExpoPushToken[random-token-3]';

        $this->expo->subscribe($channel, [$token1, $token2, $token3]);
        $subs = $this->expo->getSubscriptions($channel);

        $this->assertSame([$token1, $token2, $token3], $subs);

        $this->expo->unsubscribe($channel, [$token1, $token2]);
        $subs = $this->expo->getSubscriptions($channel);

        $this->assertSame([$token3], $subs);
    }

    /** @test */
    public function channel_is_deleted_when_all_subscriptions_are_removed()
    {
        $channel = 'default';
        $token1 = 'ExpoPushToken[random-token-1]';
        $token2 = 'ExpoPushToken[random-token-2]';

        $this->expo->subscribe($channel, [$token1, $token2]);
        $subs = $this->expo->getSubscriptions($channel);

        $this->assertSame([$token1, $token2], $subs);

        $this->expo->unsubscribe($channel, [$token1, $token2]);
        $subs = $this->expo->getSubscriptions($channel);

        $this->assertNull($subs);
    }
}
