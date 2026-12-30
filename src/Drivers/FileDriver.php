<?php

namespace ExpoSDK\Drivers;

use ExpoSDK\Exceptions\FileDoesntExistException;
use ExpoSDK\File;

class FileDriver extends Driver
{
    /**
     * The storage file object
     *
     * @var File
     */
    private $file;

    public function __construct(array $config)
    {
        $this->build($config);
    }

    /**
     * Builds the driver instance
     *
     * @throws FileDoesntExistException
     */
    protected function build(array $config): void
    {
        if (empty($config['path'])) {
            throw new FileDoesntExistException(
                'The file driver requires a path to an existing .json file, e.g. Expo::driver(\'file\', [\'path\' => \'/path/to/expo.json\']). '
                . 'Keep it outside of the vendor directory, which is replaced when the package is updated.'
            );
        }

        $this->file = new File($config['path']);
    }

    /**
     * Stores tokens for a channel
     */
    public function store(string $channel, array $tokens): bool
    {
        return $this->file->update(function (object $store) use ($channel, $tokens) {
            $subs = array_merge($this->getTokens($store, $channel), array_values($tokens));

            // Reindex so gaps in the keys don't turn the list into a JSON object
            $store->{$channel} = array_values(array_unique($subs));
        });
    }

    /**
     * Retrieves a channels subscriptions
     *
     * @return array|null
     */
    public function retrieve(string $channel)
    {
        $store = $this->file->read();

        return isset($store->{$channel})
            ? $this->getTokens($store, $channel)
            : null;
    }

    /**
     * Removes subscriptions from a channel
     */
    public function forget(string $channel, array $tokens): bool
    {
        return $this->file->update(function (object $store) use ($channel, $tokens) {
            $subs = array_diff($this->getTokens($store, $channel), $tokens);

            // delete channel if there are no more subscriptions
            if (count($subs) === 0) {
                unset($store->{$channel});
            } else {
                $store->{$channel} = array_values($subs);
            }
        });
    }

    /**
     * Gets the tokens of a channel from the store
     *
     * Channels saved by older versions can be an object instead of a list, so they are converted
     */
    private function getTokens(object $store, string $channel): array
    {
        return array_values((array) ($store->{$channel} ?? []));
    }
}
