<?php

declare(strict_types=1);

namespace Yoked\Tests\Support;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * An HTTP client for the Anthropic SDK that never leaves the process: it keeps each request and
 * answers with a recorded response.
 */
final class RecordingTransport implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @param list<ResponseInterface> $responses */
    public function __construct(private array $responses)
    {
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        return array_shift($this->responses) ?? new Response(500, [], '{"type":"error","error":{"type":"api_error","message":"No response recorded."}}');
    }

    /**
     * A streamed Messages response: one event per item.
     *
     * @param list<array<string, mixed>> $events
     */
    public static function stream(array $events): ResponseInterface
    {
        $body = '';
        foreach ($events as $event) {
            $body .= 'event: ' . $event['type'] . "\ndata: " . json_encode($event) . "\n\n";
        }
        return new Response(200, ['content-type' => 'text/event-stream', 'request-id' => 'req_test'], $body);
    }
}
