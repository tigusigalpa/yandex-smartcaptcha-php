<?php

declare(strict_types=1);

namespace Tigusigalpa\YandexSmartCaptcha\Tests\Unit;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Tigusigalpa\YandexCloudClient\Auth\IamTokenManager;
use Tigusigalpa\YandexSmartCaptcha\DTO\CaptchaInfo;
use Tigusigalpa\YandexSmartCaptcha\DTO\Operation;
use Tigusigalpa\YandexSmartCaptcha\DTO\SecretKey;
use Tigusigalpa\YandexSmartCaptcha\DTO\ValidationResult;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\AuthenticationException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\ConfigurationException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\InvalidResponseException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\NotFoundException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\OperationFailedException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\OperationTimeoutException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\RateLimitException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\SmartCaptchaException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\TransportException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\ValidationException;
use Tigusigalpa\YandexSmartCaptcha\SmartCaptchaClient;

class SmartCaptchaClientTest extends TestCase
{
    private array $history = [];

    private function http(array $responses = [], array $defaults = []): Client
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new Client(['handler' => $stack] + $defaults);
    }

    private static function json(array $data, int $status = 200): Response
    {
        return new Response($status, [], json_encode((object) $data, JSON_THROW_ON_ERROR));
    }

    private static function captcha(): array
    {
        return [
            'id' => 'captcha',
            'folderId' => 'folder',
            'cloudId' => 'cloud',
            'clientKey' => 'example-client-key',
            'createdAt' => '2026-12-01T10:00:00Z',
            'name' => 'contact-form',
            'complexity' => 'MEDIUM',
            'preCheckType' => 'CHECKBOX',
            'challengeType' => 'IMAGE_TEXT',
            'allowedSites' => ['example.com'],
            'suspend' => false,
            'disallowDataProcessing' => true,
            'description' => '',
            'labels' => ['env' => 'test'],
            'deletionProtection' => false,
            'turnOffHostnameCheck' => false,
            'styleJson' => '{}',
            'overrideVariants' => [],
            'securityRules' => [['priority' => '999999']],
        ];
    }

    public function testValidationUsesSeparateTransportAndFormEncoding(): void
    {
        $validator = $this->http(
            [self::json(['status' => 'ok', 'host' => 'Example.COM.:8080', 'message' => ''])],
            ['headers' => ['Authorization' => 'Bearer unrelated'], 'verify' => false, 'debug' => true]
        );
        $client = new SmartCaptchaClient(httpClient: $this->http(), validationClient: $validator);
        $client->setIamToken('management-token');

        $result = $client->validate('one+use=token', 'example-secret', '2001:db8::1');

        self::assertTrue($result->isValid());
        self::assertSame(['status' => 'ok', 'message' => '', 'host' => 'Example.COM.:8080'], $result->toArray());
        self::assertCount(1, $this->history);
        $request = $this->history[0]['request'];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://smartcaptcha.cloud.yandex.ru/validate', (string) $request->getUri());
        self::assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
        self::assertFalse($request->hasHeader('Authorization'));
        parse_str((string) $request->getBody(), $form);
        self::assertSame(['secret' => 'example-secret', 'token' => 'one+use=token', 'ip' => '2001:db8::1'], $form);
        self::assertTrue($this->history[0]['options']['verify']);
        self::assertFalse($this->history[0]['options']['debug']);
        self::assertFalse($this->history[0]['options']['allow_redirects']);
    }

    public function testRejectedAndUnverifiedResponsesStayInvalid(): void
    {
        $client = new SmartCaptchaClient(httpClient: $this->http([
            self::json(['status' => 'failed', 'message' => 'Invalid or expired Token.']),
            self::json(['status' => 'ok', 'host' => '']),
            self::json(['status' => 'ok']),
            self::json(['status' => 'failed', 'host' => 'example.com']),
        ]));

        foreach (array_fill(0, 4, 'test-token') as $token) {
            self::assertFalse($client->validate($token, 'example-secret')->isValid());
        }
        self::assertCount(4, $this->history);
        parse_str((string) $this->history[0]['request']->getBody(), $form);
        self::assertArrayNotHasKey('ip', $form);
    }

    public function testBlankTokenSkipsTheNetwork(): void
    {
        $client = new SmartCaptchaClient(httpClient: $this->http());

        self::assertFalse($client->validate(' ', 'example-secret')->isValid());
        self::assertSame([], $this->history);
    }

    public function testBlankSecretIsAConfigurationError(): void
    {
        $this->expectException(ConfigurationException::class);
        (new SmartCaptchaClient(httpClient: $this->http()))->validate('token', ' ');
    }

    public function testInvalidIpIsARequestError(): void
    {
        $this->expectException(ValidationException::class);
        (new SmartCaptchaClient(httpClient: $this->http()))->validate('token', 'secret', 'invalid');
    }

    public static function invalidValidationBodies(): iterable
    {
        yield 'empty' => [''];
        yield 'malformed' => ['{'];
        yield 'null' => ['null'];
        yield 'list' => ['[]'];
        yield 'missing status' => ['{}'];
        yield 'unknown status' => ['{"status":"unknown"}'];
        yield 'boolean status' => ['{"status":true}'];
        yield 'array host' => ['{"status":"ok","host":["example.com"]}'];
        yield 'bad port' => ['{"status":"ok","host":"example.com:99999"}'];
        yield 'bad hostname' => ['{"status":"ok","host":"example..com"}'];
        yield 'wrong message type' => ['{"status":"ok","host":"example.com","message":42}'];
    }

    #[DataProvider('invalidValidationBodies')]
    public function testInvalidValidationResponsesThrow(string $body): void
    {
        $this->expectException(InvalidResponseException::class);
        (new SmartCaptchaClient(httpClient: $this->http([new Response(200, [], $body)])))
            ->validate('token', 'secret');
    }

    public static function httpErrors(): iterable
    {
        yield [302, SmartCaptchaException::class];
        yield [400, ValidationException::class];
        yield [401, AuthenticationException::class];
        yield [403, AuthenticationException::class];
        yield [404, NotFoundException::class];
        yield [408, TransportException::class];
        yield [409, SmartCaptchaException::class];
        yield [422, ValidationException::class];
        yield [429, RateLimitException::class];
        foreach ([500, 502, 503, 504] as $status) {
            yield [$status, TransportException::class];
        }
    }

    #[DataProvider('httpErrors')]
    public function testHttpErrorsAreSanitized(int $status, string $type): void
    {
        $response = new Response($status, ['Location' => 'https://example.invalid'], '{"message":"sensitive"}');
        $client = new SmartCaptchaClient(httpClient: $this->http([$response], ['http_errors' => true]));

        try {
            $client->validate('token', 'secret', '192.0.2.1');
            self::fail('Expected an HTTP exception.');
        } catch (SmartCaptchaException $exception) {
            self::assertInstanceOf($type, $exception);
            self::assertSame($status, $exception->getCode());
            self::assertStringNotContainsString('sensitive', $exception->getMessage());
            self::assertNull($exception->getPrevious());
            self::assertCount(1, $this->history);
        }
    }

    public function testNetworkFailureIsLoggedWithoutCredentialsAndIsNotRetried(): void
    {
        $logger = new class extends AbstractLogger {
            public array $events = [];

            public function log($level, $message, array $context = []): void
            {
                $this->events[] = [(string) $message, $context];
            }
        };
        $failure = new ConnectException(
            'raw-failure-with-secret',
            new Request('POST', 'https://smartcaptcha.cloud.yandex.ru/validate')
        );
        $client = new SmartCaptchaClient(httpClient: $this->http([$failure]), logger: $logger);

        try {
            $client->validate('example-token', 'example-secret');
            self::fail('Expected a transport exception.');
        } catch (TransportException $exception) {
            self::assertNull($exception->getPrevious());
            self::assertStringNotContainsString('raw-failure', $exception->getMessage());
            self::assertSame([['SmartCaptcha transport failed.', []]], $logger->events);
            self::assertCount(1, $this->history);
        }
    }

    public function testHttpExceptionFromCustomHandlerStillUsesStatus(): void
    {
        $failure = new ServerException(
            'sensitive body',
            new Request('GET', 'https://example.invalid'),
            new Response(503)
        );
        $this->expectException(TransportException::class);
        $this->expectExceptionCode(503);
        (new SmartCaptchaClient(httpClient: $this->http([$failure])))->validate('token', 'secret');
    }

    public function testMissingManagementCredentialsFailBeforeSendingARequest(): void
    {
        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('IAM token is required');
        (new SmartCaptchaClient(httpClient: $this->http()))->getCaptcha('captcha');
    }

    public function testFixedManagementEndpointAndListFormat(): void
    {
        $client = new SmartCaptchaClient(httpClient: $this->http([
            self::json(self::captcha()),
            self::json(['resources' => [self::captcha()]]),
            self::json(['resources' => []]),
        ], ['base_uri' => 'https://example.invalid/']));
        self::assertSame($client, $client->setIamToken('example-iam'));
        self::assertEquals(self::captcha(), $client->getCaptcha('captcha+id')->toArray());
        $list = $client->listCaptchas('folder', pageSize: 1, pageToken: 'legacy');
        self::assertSame('captcha', $list['captchas'][0]->id);
        self::assertNull($list['nextPageToken']);
        self::assertSame(['captchas' => [], 'nextPageToken' => null], $client->listCaptchas('folder'));
        $request = $this->history[0]['request'];
        self::assertSame('Bearer example-iam', $request->getHeaderLine('Authorization'));
        self::assertSame(
            'https://smartcaptcha.api.cloud.yandex.net/smartcaptcha/v1/captchas/captcha%2Bid',
            (string) $request->getUri()
        );
        self::assertSame('folderId=folder', $this->history[1]['request']->getUri()->getQuery());
    }

    public function testMissingResourcesCannotLookLikeAnEmptyList(): void
    {
        $client = (new SmartCaptchaClient(httpClient: $this->http([self::json(['captchas' => []])])))
            ->setIamToken('example-iam');
        $this->expectException(InvalidResponseException::class);
        $client->listCaptchas('folder');
    }

    public function testInvalidListElementCannotLookLikeAResource(): void
    {
        $client = (new SmartCaptchaClient(httpClient: $this->http([self::json(['resources' => ['invalid']])])))
            ->setIamToken('example-iam');
        $this->expectException(InvalidResponseException::class);
        $client->listCaptchas('folder');
    }

    public function testInvalidIdentifiersAndPayloadAreRejectedBeforeSending(): void
    {
        $client = (new SmartCaptchaClient(httpClient: $this->http()))->setIamToken('example-iam');
        $requests = [
            static fn () => $client->listCaptchas(''),
            static fn () => $client->getCaptcha('..'),
            static fn () => $client->createCaptchaAsync('folder', "\xB1"),
        ];

        foreach ($requests as $request) {
            try {
                $request();
                self::fail('Expected an invalid request to be rejected.');
            } catch (ValidationException $exception) {
                self::assertNull($exception->getPrevious());
            }
        }

        self::assertSame([], $this->history);
    }

    public function testOAuthExchangeIsLazyAndCachedAndCanSwitchToStaticIam(): void
    {
        $client = new SmartCaptchaClient(
            oauthToken: 'example-oauth',
            httpClient: $this->http(array_fill(0, 3, self::json(self::captcha()))),
            authClient: $this->http([self::json(['iamToken' => 'example-iam'])])
        );
        self::assertSame([], $this->history);
        $client->getCaptcha('captcha');
        $client->getCaptcha('captcha');
        $client->setIamToken('new-iam')->getCaptcha('captcha');
        self::assertCount(4, $this->history);
        self::assertSame(
            'https://iam.api.cloud.yandex.net/iam/v1/tokens',
            (string) $this->history[0]['request']->getUri()
        );
        self::assertSame('Bearer example-iam', $this->history[2]['request']->getHeaderLine('Authorization'));
        self::assertSame('Bearer new-iam', $this->history[3]['request']->getHeaderLine('Authorization'));
    }

    public function testTokenManagerFailureDoesNotExposeUpstreamException(): void
    {
        $manager = new IamTokenManager('example-oauth', $this->http([new Response(401, [], 'sensitive')]));
        $client = (new SmartCaptchaClient(httpClient: $this->http()))->setTokenManager($manager);

        try {
            $client->getCaptcha('captcha');
            self::fail('Expected an authentication exception.');
        } catch (AuthenticationException $exception) {
            self::assertNull($exception->getPrevious());
            self::assertStringNotContainsString('sensitive', $exception->getMessage());
            self::assertCount(1, $this->history);
        }
    }

    public static function malformedCredentials(): iterable
    {
        yield ['setIamToken', "invalid\nvalue"];
        yield ['setIamToken', ''];
        yield ['setOAuthToken', ' '];
    }

    #[DataProvider('malformedCredentials')]
    public function testRejectsMalformedCredentials(string $setter, string $token): void
    {
        $this->expectException(AuthenticationException::class);
        (new SmartCaptchaClient())->$setter($token);
    }

    public function testCreateWaitsForFinalResourceAndQueriesOperationHost(): void
    {
        $client = (new SmartCaptchaClient(httpClient: $this->http([
            self::json(['id' => 'operation', 'done' => false, 'metadata' => ['captchaId' => 'not-the-result']]),
            self::json(['id' => 'operation', 'done' => true, 'response' => self::captcha()]),
        ])))->setIamToken('example-iam');

        self::assertSame('captcha', $client->createCaptcha('folder', 'contact-form', ['labels' => []])->id);
        self::assertSame('POST', $this->history[0]['request']->getMethod());
        self::assertStringContainsString('"labels":{}', (string) $this->history[0]['request']->getBody());
        self::assertSame(
            'https://operation.api.cloud.yandex.net/operations/operation',
            (string) $this->history[1]['request']->getUri()
        );
        self::assertSame('Bearer example-iam', $this->history[1]['request']->getHeaderLine('Authorization'));
    }

    public function testUpdatePreservesFalseAndEmptyListAndCanExplicitlyResetFields(): void
    {
        $client = (new SmartCaptchaClient(httpClient: $this->http([
            self::json(['id' => 'update1']),
            self::json(['id' => 'update2', 'done' => true, 'response' => self::captcha()]),
        ])))->setIamToken('example-iam');

        self::assertFalse($client->updateCaptchaAsync('captcha', ['deletionProtection' => false])->done);
        self::assertSame('captcha', $client->updateCaptcha('captcha', [
            'updateMask' => ' allowedSites,description,labels,styleJson ',
            'allowedSites' => [],
            'description' => null,
            'labels' => [],
        ])->id);

        self::assertSame('PATCH', $this->history[0]['request']->getMethod());
        self::assertSame(
            '{"deletionProtection":false,"updateMask":"deletionProtection"}',
            (string) $this->history[0]['request']->getBody()
        );
        self::assertSame(
            '{"allowedSites":[],"labels":{},"updateMask":"allowedSites,description,labels,styleJson"}',
            (string) $this->history[1]['request']->getBody()
        );
    }

    public static function invalidMasks(): iterable
    {
        yield [[]];
        yield [['updateMask' => null, 'name' => 'test']];
        yield [['updateMask' => 'name', 'description' => 'test']];
        yield [['updateMask' => 'name,name']];
        yield [['updateMask' => 'suspend']];
        yield [['updateMask' => '*']];
    }

    #[DataProvider('invalidMasks')]
    public function testInvalidMasksFailWithoutARequest(array $updates): void
    {
        $this->expectException(ValidationException::class);
        (new SmartCaptchaClient(httpClient: $this->http()))->updateCaptchaAsync('captcha', $updates);
    }

    public function testDeleteAndCancellationPreserveTheirAsyncResponses(): void
    {
        $deleted = ['id' => 'operation', 'done' => false, 'metadata' => ['captchaId' => 'captcha']];
        $client = (new SmartCaptchaClient(httpClient: $this->http([
            self::json($deleted),
            self::json(['id' => 'operation', 'done' => true, 'response' => (object) []]),
            self::json(['id' => 'operation', 'done' => true, 'error' => ['code' => 1]]),
        ])))->setIamToken('example-iam');

        self::assertSame($deleted, $client->deleteCaptcha('captcha'));
        self::assertSame([], $client->getOperation('operation')->result());
        self::assertSame(['code' => 1], $client->cancelOperation('operation')->error);
        self::assertSame('DELETE', $this->history[0]['request']->getMethod());
        self::assertSame('GET', $this->history[2]['request']->getMethod());
        self::assertSame(
            'https://operation.api.cloud.yandex.net/operations/operation:cancel',
            (string) $this->history[2]['request']->getUri()
        );
    }

    public function testPollingOperationFailureDoesNotExposeProviderMessage(): void
    {
        $client = new SmartCaptchaClient();
        $operation = Operation::fromArray(['id' => 'op', 'error' => ['code' => 7, 'message' => 'raw-message']]);

        try {
            $client->waitForOperation($operation);
            self::fail('Expected a failed operation.');
        } catch (OperationFailedException $exception) {
            self::assertSame('op', $exception->operationId);
            self::assertSame(7, $exception->getCode());
            self::assertStringNotContainsString('raw-message', $exception->getMessage());
        }
    }

    public function testPollingSleepsWithinDeadlineAndDoesNotResubmitMutation(): void
    {
        $client = (new SmartCaptchaClient(
            httpClient: $this->http([self::json(['id' => 'op'])], ['timeout' => 1]),
            operationTimeout: 0.1,
            pollInterval: 5.0
        ))->setIamToken('example-iam');
        try {
            $client->waitForOperation('op');
            self::fail('Expected operation timeout.');
        } catch (OperationTimeoutException $exception) {
            self::assertSame('op', $exception->operationId);
            self::assertCount(1, $this->history);
            self::assertLessThanOrEqual(0.1, $this->history[0]['options']['timeout']);
        }
    }

    public function testPollingRejectsMismatchedOperationId(): void
    {
        $client = (new SmartCaptchaClient(httpClient: $this->http([self::json(['id' => 'different'])])))
            ->setIamToken('example-iam');
        $this->expectException(InvalidResponseException::class);
        $client->waitForOperation('requested');
    }

    public function testPollingSurfacesServiceFailureWithoutASecondRequest(): void
    {
        $client = (new SmartCaptchaClient(httpClient: $this->http([new Response(503)])))
            ->setIamToken('example-iam');

        try {
            $client->waitForOperation('pending');
            self::fail('Expected the status query to fail.');
        } catch (TransportException $exception) {
            self::assertSame(503, $exception->getCode());
            self::assertCount(1, $this->history);
        }
    }

    public function testRejectsUnboundedOperationConfiguration(): void
    {
        $this->expectException(ConfigurationException::class);
        new SmartCaptchaClient(operationTimeout: INF);
    }

    public function testPendingOperationHasNoResult(): void
    {
        $this->expectException(InvalidResponseException::class);
        Operation::fromArray(['id' => 'pending', 'metadata' => ['captchaId' => 'demo']])->result();
    }

    public static function invalidOperations(): iterable
    {
        yield [[]];
        yield [['id' => 'op', 'done' => 'true']];
        yield [['id' => 'op', 'done' => true]];
        yield [['id' => 'op', 'done' => true, 'response' => ['x'], 'error' => ['code' => 1]]];
        yield [['id' => 'op', 'response' => ['id' => 'unexpected']]];
        yield [['id' => 'op', 'error' => ['code' => '1']]];
    }

    #[DataProvider('invalidOperations')]
    public function testRejectsMalformedOperations(array $data): void
    {
        $this->expectException(InvalidResponseException::class);
        Operation::fromArray($data);
    }

    public function testSecretKeyCanBeReadExplicitlyAndIsRedactedInDebugAndJson(): void
    {
        $client = (new SmartCaptchaClient(httpClient: $this->http([self::json(['serverKey' => 'example-key'])])))
            ->setIamToken('example-iam');
        $key = $client->getSecretKey('captcha');
        self::assertSame('example-key', $key->serverKey);
        self::assertSame(['serverKey' => 'example-key'], $key->toArray());
        self::assertSame('{"serverKey":"[redacted]"}', json_encode($key));
        self::assertSame(['serverKey' => '[redacted]'], $key->__debugInfo());
        self::assertSame(['authenticated' => true], $client->__debugInfo());
        self::assertStringEndsWith('/captcha:getSecretKey', (string) $this->history[0]['request']->getUri());

        $this->expectException(LogicException::class);
        serialize($key);
    }

    public function testClientCannotBeSerializedWithCredentials(): void
    {
        $this->expectException(LogicException::class);
        serialize((new SmartCaptchaClient())->setIamToken('example-iam'));
    }

    public function testRejectsMissingServerKey(): void
    {
        $this->expectException(InvalidResponseException::class);
        SecretKey::fromArray(['serverKey' => '']);
    }

    public static function malformedCaptchas(): iterable
    {
        yield [['id' => '']];
        yield [['labels' => ['env' => false]]];
        yield [['allowedSites' => [1]]];
        yield [['styleJson' => []]];
        yield [['suspend' => 'false']];
        yield [['securityRules' => ['not-an-object']]];
    }

    #[DataProvider('malformedCaptchas')]
    public function testRejectsMalformedCaptchaFields(array $updates): void
    {
        $this->expectException(InvalidResponseException::class);
        CaptchaInfo::fromArray($updates + self::captcha());
    }

    public function testCheckIsStrictWhenValidationResultIsConstructedDirectly(): void
    {
        self::assertFalse((new ValidationResult('ok'))->isValid());
        self::assertTrue((new ValidationResult('ok', host: 'localhost'))->isValid());
    }
}
