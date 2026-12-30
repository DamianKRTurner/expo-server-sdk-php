<?php

namespace ExpoSDK;

use ExpoSDK\Exceptions\FileDoesntExistException;
use ExpoSDK\Exceptions\InvalidFileException;
use ExpoSDK\Exceptions\UnableToReadFileException;
use ExpoSDK\Exceptions\UnableToWriteFileException;
use JsonException;

class File
{
    /** @var string */
    private $path;

    public function __construct(string $path)
    {
        $this->path = $path;

        if (! $this->isValidPath($path)) {
            throw new FileDoesntExistException(sprintf(
                'The file %s does not exist.',
                $path
            ));
        }

        if (! $this->isJson($path)) {
            throw new InvalidFileException(sprintf(
                'The storage file must have a .json extension.'
            ));
        }

        // Fail early if the contents are invalid
        $this->read();
    }

    /**
     * Check if the file path is valid and exists
     */
    private function isValidPath(string $path): bool
    {
        return strlen($path) > 0 && file_exists($path);
    }

    /**
     * Check if the file has a json extension
     */
    private function isJson(string $path): bool
    {
        return Utils::strEndsWith($path, '.json');
    }

    /**
     * Reads the files contents
     *
     * @throws InvalidFileException
     * @throws UnableToReadFileException
     */
    public function read(): object
    {
        $handle = @fopen($this->path, 'r');

        if ($handle === false) {
            throw $this->unableToRead();
        }

        try {
            if (! flock($handle, LOCK_SH)) {
                throw $this->unableToRead();
            }

            return $this->readFrom($handle);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Writes content to the file
     *
     * @throws UnableToWriteFileException
     */
    public function write(object $contents): bool
    {
        return $this->withExclusiveLock(function ($handle) use ($contents) {
            $this->writeTo($handle, $contents);
        });
    }

    /**
     * Changes the files contents, without other processes being able to change it in the meantime
     *
     * @param callable $callback Receives the current contents, and changes them in place
     *
     * @throws InvalidFileException
     * @throws UnableToReadFileException
     * @throws UnableToWriteFileException
     */
    public function update(callable $callback): bool
    {
        return $this->withExclusiveLock(function ($handle) use ($callback) {
            $contents = $this->readFrom($handle);

            $callback($contents);

            $this->writeTo($handle, $contents);
        });
    }

    /**
     * Empties the files contents
     */
    public function empty(): void
    {
        $this->write(new \stdClass());
    }

    /**
     * Runs a callback with the file opened and locked, closing the file releases the lock
     *
     * @throws UnableToWriteFileException
     */
    private function withExclusiveLock(callable $callback): bool
    {
        $handle = @fopen($this->path, 'r+');

        if ($handle === false) {
            throw $this->unableToWrite();
        }

        try {
            if (! flock($handle, LOCK_EX)) {
                throw $this->unableToWrite();
            }

            $callback($handle);
        } finally {
            fclose($handle);
        }

        return true;
    }

    /**
     * Reads and decodes the contents of an open file
     *
     * @param resource $handle
     */
    private function readFrom($handle): object
    {
        $json = stream_get_contents($handle);

        if ($json === false) {
            throw $this->unableToRead();
        }

        if (trim($json) === '') {
            return new \stdClass();
        }

        $contents = json_decode($json);

        // An empty array is how PHP encodes an empty list of channels
        if ($contents === []) {
            return new \stdClass();
        }

        if (! is_object($contents)) {
            throw new InvalidFileException(sprintf(
                'The file %s must contain a JSON object. It has been left unchanged, repair or empty it to continue.',
                $this->path
            ));
        }

        return $contents;
    }

    /**
     * Encodes and writes the contents of an open file
     *
     * @param resource $handle
     */
    private function writeTo($handle, object $contents): void
    {
        // Encode before touching the file, so it is left unchanged on failure
        try {
            $json = json_encode($contents, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw $this->unableToWrite($e);
        }

        $written = rewind($handle)
            && @fwrite($handle, $json) === strlen($json)
            && ftruncate($handle, strlen($json))
            && fflush($handle);

        if (! $written) {
            throw $this->unableToWrite();
        }
    }

    private function unableToRead(): UnableToReadFileException
    {
        return new UnableToReadFileException(sprintf('Unable to read file at %s.', $this->path));
    }

    private function unableToWrite(?JsonException $previous = null): UnableToWriteFileException
    {
        $message = sprintf('Unable to write file at %s.', $this->path);

        if ($previous) {
            $message .= ' ' . $previous->getMessage();
        }

        return new UnableToWriteFileException($message, 0, $previous);
    }
}
