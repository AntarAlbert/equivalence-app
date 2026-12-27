<?php

declare(strict_types=1);

namespace App\Tests\Config;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SessionEndpointsTest extends WebTestCase
{
    public function testSignedOutVisitorReceivesJson401InsteadOfRedirect(): void
    {
        $client = static::createClient();

        foreach ([['GET', '/session/status'], ['POST', '/session/keepalive']] as [$method, $path]) {
            $client->request($method, $path, server: ['HTTP_ACCEPT' => 'application/json']);

            self::assertResponseStatusCodeSame(401);
            $data = json_decode((string) $client->getResponse()->getContent(), true);
            self::assertTrue($data['expired']);
            self::assertSame('/login', $data['loginUrl']);
        }
    }
}
