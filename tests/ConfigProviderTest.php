<?php

declare(strict_types=1);

namespace Componenta\Http\Psr7\Slim\Tests;

use Componenta\Config\ConfigFactory;
use Componenta\Config\Environment;
use Componenta\DI\ContainerFactory;
use Componenta\Http\Psr7\Slim\ConfigProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UploadedFileFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;
use Slim\Psr7\Factory\RequestFactory;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Psr7\Factory\UploadedFileFactory;
use Slim\Psr7\Factory\UriFactory;

final class ConfigProviderTest extends TestCase
{
    public function testCreatesEveryPsr17ServiceThroughConfigurationAndDi(): void
    {
        $composition = (new ConfigFactory())->create(new Environment([]), new ConfigProvider());
        $container = (new ContainerFactory())->create($composition->config, $composition->dependencies);

        foreach ([
            RequestFactoryInterface::class => RequestFactory::class,
            ResponseFactoryInterface::class => ResponseFactory::class,
            ServerRequestFactoryInterface::class => ServerRequestFactory::class,
            StreamFactoryInterface::class => StreamFactory::class,
            UploadedFileFactoryInterface::class => UploadedFileFactory::class,
            UriFactoryInterface::class => UriFactory::class,
        ] as $interface => $factoryClass) {
            $factory = $container->get($interface);
            self::assertInstanceOf($factoryClass, $factory);
            self::assertSame($container->get($factoryClass), $factory);
        }

        self::assertSame('POST', $container->get(RequestFactoryInterface::class)->createRequest('POST', '/orders')->getMethod());
        self::assertSame(202, $container->get(ResponseFactoryInterface::class)->createResponse(202)->getStatusCode());
        self::assertSame('PUT', $container->get(ServerRequestFactoryInterface::class)->createServerRequest('PUT', '/orders')->getMethod());
        $stream = $container->get(StreamFactoryInterface::class)->createStream('abc');
        self::assertSame('abc', (string) $stream);
        $upload = $container->get(UploadedFileFactoryInterface::class)->createUploadedFile($stream, 3, UPLOAD_ERR_OK, 'sample.txt');
        self::assertSame('sample.txt', $upload->getClientFilename());
        self::assertSame($stream, $upload->getStream());
        self::assertSame('abc', (string) $upload->getStream());
        self::assertSame('/orders', $container->get(UriFactoryInterface::class)->createUri('/orders')->getPath());
    }

    public function testResponsePreservesItsBodyAndTheResourceCursor(): void
    {
        $composition = (new ConfigFactory())->create(new Environment([]), new ConfigProvider());
        $container = (new ContainerFactory())->create($composition->config, $composition->dependencies);

        $resource = fopen('php://temp', 'r+b');
        self::assertIsResource($resource);

        try {
            self::assertSame(6, fwrite($resource, 'abcdef'));
            self::assertSame(0, fseek($resource, 2));
            $body = $container->get(StreamFactoryInterface::class)->createStreamFromResource($resource);
            $response = $container->get(ResponseFactoryInterface::class)->createResponse(202, 'Queued')->withBody($body);
            $updated = $response->withHeader('X-Job', 'import');

            self::assertSame(202, $updated->getStatusCode());
            self::assertSame('Queued', $updated->getReasonPhrase());
            self::assertSame($body, $updated->getBody());
            self::assertSame(2, $body->tell());
            self::assertFalse($response->hasHeader('X-Job'));
            self::assertSame('import', $updated->getHeaderLine('X-Job'));
            self::assertSame('cdef', $body->getContents());
            self::assertSame($resource, $body->detach());
            self::assertSame(6, ftell($resource));
        } finally {
            if (is_resource($resource)) {
                fclose($resource);
            }
        }
    }
}
