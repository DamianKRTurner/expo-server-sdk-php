<?php

namespace ExpoSDK;

use ExpoSDK\Exceptions\ExpoException;
use GuzzleHttp\Client;
use JsonException;
use Psr\Http\Message\ResponseInterface;

class ExpoClient
{
    public const EXPO_BASE_URL = 'https://exp.host/--/api/v2';

    /**
     * The Expo access token
     *
     * @var string
     */
    private $accessToken = null;

    /** @var Client */
    private $client;

    /** @var ExpoErrorManager */
    private $errors;

    public function __construct(array $options = [])
    {
        $this->client = new Client($options);

        $this->errors = new ExpoErrorManager();
    }

    /**
     * Sends push notification messages to the Expo api
     *
     * @throws ExpoException
     */
    public function sendPushNotifications(array $messages): ExpoResponse
    {
        $tokens = $this->getTokens($messages);
        $actualMessageCount = count($tokens);
        [$compressed, $body] = $this->compressBody($messages);
        $headers = $this->getDefaultHeaders();

        if ($compressed) {
            $headers['Content-Encoding'] = 'gzip';
        }

        $response = $this->client->post(self::EXPO_BASE_URL . '/push/send', [
            'http_errors' => false,
            'headers' => $headers,
            'body' => $body,
        ]);

        $result = $this->parseResponse($response);

        if (! is_array($result['data'] ?? null)) {
            throw new ExpoException(
                'Expected Expo to respond with a list of tickets but received data of another type'
            );
        }

        if (count($result['data']) !== $actualMessageCount) {
            throw new ExpoException(sprintf(
                'Expected Expo to respond with %s %s but received %s',
                $actualMessageCount,
                $actualMessageCount === 1 ? 'ticket' : 'tickets',
                count($result['data'])
            ));
        }

        return new ExpoResponse($response, $tokens);
    }

    /**
     * Retrieves push notification receipts from the Expo api
     *
     * @throws ExpoException
     */
    public function getPushNotificationReceipts(array $ticketIds): ExpoResponse
    {
        [$compressed, $body] = $this->compressBody([
            // Reindex so gaps in the keys don't turn the list into a JSON object
            'ids' => array_values($ticketIds),
        ]);

        $headers = $this->getDefaultHeaders();

        if ($compressed) {
            $headers['Content-Encoding'] = 'gzip';
        }

        $response = $this->client->post(self::EXPO_BASE_URL . '/push/getReceipts', [
            'http_errors' => false,
            'headers' => $headers,
            'body' => $body,
        ]);

        $result = $this->parseResponse($response);

        if (! is_array($result['data'] ?? null)) {
            throw new ExpoException(
                'Expected Expo to respond with a map from receipt IDs to receipts but received data of another type'
            );
        }

        return new ExpoResponse($response);
    }

    /**
     * Decodes a response from the Expo api
     *
     * @throws ExpoException if the request failed, or the body has errors or is not a JSON object or array
     */
    private function parseResponse(ResponseInterface $response): array
    {
        $statusCode = $response->getStatusCode();

        if ($statusCode !== 200) {
            throw $this->errors->parseErrorResponse($response);
        }

        $textBody = (string) $response->getBody();
        $result = json_decode($textBody, true);

        if (! is_array($result)) {
            throw $this->errors->getTextResponseError($textBody, $statusCode);
        }

        if (array_key_exists('errors', $result)) {
            throw $this->errors->getErrorFromResult($result, $statusCode);
        }

        return $result;
    }

    /**
     * Set the Expo access token
     */
    public function setAccessToken(string $accessToken): void
    {
        $this->accessToken = $accessToken;
    }

    /**
     * Get the clients request headers
     */
    private function getDefaultHeaders(): array
    {
        $headers = [
            'Host' => 'exp.host',
            'Accept' => 'application/json',
            'Accept-Encoding' => 'gzip, deflate',
            'Content-Type' => 'application/json',
        ];

        if ($this->accessToken) {
            $headers['Authorization'] = "Bearer {$this->accessToken}";
        }

        return $headers;
    }

    /**
     * Encodes the request body as JSON, and compresses it if > 1kib in size
     *
     * @throws ExpoException if the body can't be encoded, e.g. it contains invalid UTF-8
     */
    private function compressBody(array $value): array
    {
        try {
            $body = json_encode($value, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new ExpoException(
                sprintf('Unable to encode the request body as JSON: %s', $e->getMessage()),
                0,
                $e
            );
        }

        if ((strlen($body) / 1024) > 1) {
            $compressed = gzencode($body, 6);

            if ($compressed !== false) {
                return [true, $compressed];
            }
        }

        return [false, $body];
    }

    /**
     * Gets the token of every recipient, in the order Expo returns their tickets
     *
     * @return string[]
     */
    private function getTokens(array $messages): array
    {
        $tokens = [];

        foreach ($messages as $message) {
            foreach (Utils::arrayWrap($message['to']) as $token) {
                $tokens[] = $token;
            }
        }

        return $tokens;
    }
}
