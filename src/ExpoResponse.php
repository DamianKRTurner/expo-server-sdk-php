<?php

namespace ExpoSDK;

use Psr\Http\Message\ResponseInterface;

class ExpoResponse
{
    /** @var array */
    private $response;

    /** @var int */
    private $statusCode;

    /** @var string[] */
    private $tokens;

    /**
     * @param string[] $tokens The token each push ticket belongs to, in the same order as the tickets
     */
    public function __construct(ResponseInterface $response, array $tokens = [])
    {
        $this->tokens = $tokens;

        $this->response = json_decode(
            $response->getBody(),
            true
        );

        $this->statusCode = $response->getStatusCode();
    }

    /**
     * Checks if the request succeeded
     */
    public function ok(): bool
    {
        return $this->getStatusCode() === 200 &&
            ! array_key_exists('errors', $this->response);
    }

    /**
     * Get the http response status code
     */
    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * Gets the data from the expo response
     *
     * @return array|null
     */
    public function getData()
    {
        return $this->ok()
            ? $this->response['data']
            : null;
    }

    /**
     * Gets the push token for each ticket id, for responses to a push
     *
     * Store these to find out which token a receipt belongs to.
     * Tickets with an error are not included, as they don't have an id.
     *
     * @return array<string, string>
     */
    public function getTicketTokens(): array
    {
        $ticketTokens = [];

        foreach ($this->tokens as $index => $token) {
            $id = $this->getData()[$index]['id'] ?? null;

            if (is_string($id)) {
                $ticketTokens[$id] = $token;
            }
        }

        return $ticketTokens;
    }
}
