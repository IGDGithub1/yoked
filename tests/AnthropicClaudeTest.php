<?php

declare(strict_types=1);

namespace Yoked\Tests;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Yoked\Ai\AnthropicClaude;
use Yoked\Ai\ClaudeRequest;
use Yoked\Ai\ClaudeUnavailable;
use Yoked\Tests\Support\RecordingTransport;

/**
 * The SDK-backed client, against recorded HTTP responses: what goes over the wire and how the
 * stream is read back. Nothing here reaches the API.
 */
final class AnthropicClaudeTest extends TestCase
{
    public function testARequestStreamsWithStructuredOutputCachingAndFallbacks(): void
    {
        $transport = new RecordingTransport([RecordingTransport::stream([
            ...self::start(),
            ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'text', 'text' => '']],
            ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'text_delta', 'text' => '{"ok":']],
            ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'text_delta', 'text' => ' true}']],
            ['type' => 'content_block_stop', 'index' => 0],
            ...self::end('end_turn', 700),
        ])]);
        $claude = new AnthropicClaude('test-key', AnthropicClaude::DEFAULT_MODEL, $transport);

        $reply = $claude->send(self::request());

        self::assertSame('end_turn', $reply->stopReason);
        self::assertSame('{"ok": true}', $reply->text);
        self::assertTrue($reply->finished());
        self::assertSame('claude-opus-5-5', $reply->model);
        self::assertSame(1200, $reply->inputTokens);
        self::assertSame(700, $reply->outputTokens);
        self::assertSame(3000, $reply->cacheWriteTokens);
        self::assertSame(0, $reply->cacheReadTokens);
        self::assertSame('msg_test', $reply->requestId);

        self::assertCount(1, $transport->requests);
        $http = $transport->requests[0];
        self::assertStringEndsWith('/v1/messages', $http->getUri()->getPath());
        self::assertStringContainsString(AnthropicClaude::FALLBACK_BETA, $http->getHeaderLine('anthropic-beta'));
        $body = json_decode((string) $http->getBody(), true);
        self::assertIsArray($body);
        self::assertSame('claude-opus-5-5', $body['model']);
        self::assertTrue($body['stream']);
        self::assertSame(32000, $body['max_tokens']);
        self::assertSame('default', $body['fallbacks']);
        self::assertArrayNotHasKey('thinking', $body, 'adaptive is the only mode; leave it to the model');
        self::assertSame('high', $body['output_config']['effort']);
        self::assertSame('json_schema', $body['output_config']['format']['type']);
        self::assertSame(['type' => 'object', 'additionalProperties' => false, 'required' => ['ok'], 'properties' => ['ok' => ['type' => 'boolean']]], $body['output_config']['format']['schema']);
        // The last system block is cached; the ones before it are not marked.
        self::assertSame([
            ['type' => 'text', 'text' => 'Instructions.'],
            ['type' => 'text', 'text' => 'Candidates.', 'cache_control' => ['type' => 'ephemeral']],
        ], $body['system']);
        self::assertSame([['role' => 'user', 'content' => 'Write it.']], $body['messages']);
    }

    public function testOnlyTheTextAfterAFallbackCounts(): void
    {
        $transport = new RecordingTransport([RecordingTransport::stream([
            ...self::start(),
            ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'text', 'text' => '']],
            ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'text_delta', 'text' => '{"ok": fa']],
            ['type' => 'content_block_stop', 'index' => 0],
            ['type' => 'content_block_start', 'index' => 1, 'content_block' => [
                'type'    => 'fallback',
                'from'    => ['model' => 'claude-opus-5-5'],
                'to'      => ['model' => 'claude-opus-4-8'],
                'trigger' => ['type' => 'refusal', 'category' => 'cyber'],
            ]],
            ['type' => 'content_block_stop', 'index' => 1],
            ['type' => 'content_block_start', 'index' => 2, 'content_block' => ['type' => 'text', 'text' => '']],
            ['type' => 'content_block_delta', 'index' => 2, 'delta' => ['type' => 'text_delta', 'text' => '{"ok": true}']],
            ['type' => 'content_block_stop', 'index' => 2],
            ...self::end('end_turn', 900),
        ])]);

        $reply = (new AnthropicClaude('test-key', AnthropicClaude::DEFAULT_MODEL, $transport))->send(self::request());

        self::assertSame('{"ok": true}', $reply->text);
        self::assertIsArray($reply->content);
        self::assertCount(3, $reply->content, 'the whole reply is kept, to send back unchanged');
    }

    public function testAContinuedConversationSendsTheReplyBackUnchanged(): void
    {
        $stream = RecordingTransport::stream([
            ...self::start(),
            ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'thinking', 'thinking' => '', 'signature' => '']],
            ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'signature_delta', 'signature' => 'sig-abc']],
            ['type' => 'content_block_stop', 'index' => 0],
            ['type' => 'content_block_start', 'index' => 1, 'content_block' => ['type' => 'text', 'text' => '']],
            ['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'text_delta', 'text' => '{"ok": false}']],
            ['type' => 'content_block_stop', 'index' => 1],
            ...self::end('end_turn', 50),
        ]);
        $transport = new RecordingTransport([$stream, RecordingTransport::stream([...self::start(), ...self::end('end_turn', 5)])]);
        $claude = new AnthropicClaude('test-key', AnthropicClaude::DEFAULT_MODEL, $transport);

        $first = $claude->send(self::request());
        $claude->send(self::request()->continued($first, 'Fix it.', 'test_repair'));

        $body = json_decode((string) $transport->requests[1]->getBody(), true);
        self::assertIsArray($body);
        self::assertSame(self::sortKeys([
            ['role' => 'user', 'content' => 'Write it.'],
            ['role' => 'assistant', 'content' => [
                ['type' => 'thinking', 'signature' => 'sig-abc', 'thinking' => ''],
                ['type' => 'text', 'text' => '{"ok": false}'],
            ]],
            ['role' => 'user', 'content' => 'Fix it.'],
        ]), self::sortKeys($body['messages']));
    }

    public function testARefusalIsReportedWithItsCategory(): void
    {
        $transport = new RecordingTransport([RecordingTransport::stream([
            ...self::start(),
            ['type' => 'message_delta', 'delta' => ['stop_reason' => 'refusal', 'stop_details' => ['type' => 'refusal', 'category' => 'bio', 'explanation' => null]], 'usage' => ['output_tokens' => 3]],
            ['type' => 'message_stop'],
        ])]);

        $reply = (new AnthropicClaude('test-key', AnthropicClaude::DEFAULT_MODEL, $transport))->send(self::request());

        self::assertTrue($reply->refused());
        self::assertSame('bio', $reply->refusalCategory);
        self::assertNull($reply->text);
    }

    public function testAnApiErrorBecomesUnavailable(): void
    {
        $transport = new RecordingTransport([new Response(529, ['content-type' => 'application/json'], '{"type":"error","error":{"type":"overloaded_error","message":"Overloaded"}}')]);
        $this->expectException(ClaudeUnavailable::class);
        (new AnthropicClaude('test-key', AnthropicClaude::DEFAULT_MODEL, $transport))->send(self::request());
    }

    public function testTokensAreCounted(): void
    {
        $transport = new RecordingTransport([new Response(200, ['content-type' => 'application/json'], '{"input_tokens": 8123}')]);
        self::assertSame(8123, (new AnthropicClaude('test-key', AnthropicClaude::DEFAULT_MODEL, $transport))->countTokens(self::request()));
        self::assertStringEndsWith('/v1/messages/count_tokens', $transport->requests[0]->getUri()->getPath());
    }

    /** Nested arrays with object keys in order, so a comparison ignores key order. */
    private static function sortKeys(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value);
        }
        return array_map(self::sortKeys(...), $value);
    }

    private static function request(): ClaudeRequest
    {
        return new ClaudeRequest(
            'test',
            ['Instructions.', 'Candidates.'],
            [['role' => 'user', 'content' => 'Write it.']],
            ['type' => 'object', 'additionalProperties' => false, 'required' => ['ok'], 'properties' => ['ok' => ['type' => 'boolean']]],
        );
    }

    /** @return list<array<string, mixed>> */
    private static function start(): array
    {
        return [[
            'type'    => 'message_start',
            'message' => [
                'id'            => 'msg_test',
                'type'          => 'message',
                'role'          => 'assistant',
                'model'         => 'claude-opus-5-5',
                'content'       => [],
                'stop_reason'   => null,
                'stop_sequence' => null,
                'usage'         => ['input_tokens' => 1200, 'output_tokens' => 1, 'cache_creation_input_tokens' => 3000, 'cache_read_input_tokens' => 0],
            ],
        ]];
    }

    /** @return list<array<string, mixed>> */
    private static function end(string $stopReason, int $outputTokens): array
    {
        return [
            ['type' => 'message_delta', 'delta' => ['stop_reason' => $stopReason, 'stop_sequence' => null], 'usage' => ['output_tokens' => $outputTokens]],
            ['type' => 'message_stop'],
        ];
    }
}
