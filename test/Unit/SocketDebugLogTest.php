<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 *
 * @copyright  2026 The Horde Project
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 */

namespace Horde\Imap\Client\Test\Unit;

use Horde\Imap\Client\Test\Stub\ScriptedServer;
use Horde\Imap\Client\Test\Stub\Socket;
use Horde_Imap_Client_Exception;
use Horde_Imap_Client_Socket_Connection_Pop3;
use Horde_Imap_Client_Socket_Connection_Socket;
use Horde_Imap_Client_Socket_Pop3;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests that the debug log doesn't contain the login data of the client.
 */
#[CoversNothing]
class SocketDebugLogTest extends TestCase
{
    #[DataProvider('imapLoginProvider')]
    public function testImapLogin($capability, array $responses): void
    {
        $log = fopen('php://memory', 'w+');
        $connection = new class (array_merge(
            ['* CAPABILITY IMAP4rev1 LOGINDISABLED ' . $capability, '1 OK CAPABILITY completed.'],
            $responses,
            ['2 NO Login failed.']
        ), $log) extends Horde_Imap_Client_Socket_Connection_Socket {
            use ScriptedServer;
        };
        $client = new Socket([
            'debug' => $log,
            'password' => 'pencil',
            'username' => 'user',
            'xoauth2_token' => 'c2VjcmV0',
        ]);
        $client->setConnection($connection);

        try {
            $client->login();
            $this->fail('login() must fail.');
        } catch (Horde_Imap_Client_Exception $e) {
            $this->assertSame($e::LOGIN_AUTHENTICATIONFAILED, $e->getCode());
        }

        $this->assertNotLogged($connection->lastWord(), $log);
    }

    public static function imapLoginProvider(): array
    {
        $challenge = function ($clientFirst) {
            $nonce = substr(strrchr(base64_decode($clientFirst), '='), 1);
            return '+ ' . base64_encode('r=' . $nonce . 'server,s=c2FsdA==,i=1');
        };

        return [
            ['AUTH=CRAM-MD5', ['+ Y2hhbGxlbmdl']],
            ['AUTH=PLAIN', ['+ ']],
            ['AUTH=SCRAM-SHA-1 SASL-IR', [$challenge]],
            ['AUTH=SCRAM-SHA-1', ['+ ', $challenge]],
            ['AUTH=XOAUTH2 SASL-IR', []],
            ['AUTH=XOAUTH2', ['+ ']],
        ];
    }

    public function testApopLogin(): void
    {
        $log = fopen('php://memory', 'w+');
        $connection = new class (['+OK', '.', '+OK Logged in.', '+OK'], $log) extends Horde_Imap_Client_Socket_Connection_Pop3 {
            use ScriptedServer;
        };
        $client = new class ([
            'debug' => $log,
            'password' => 'pencil',
            'username' => 'user',
        ]) extends Horde_Imap_Client_Socket_Pop3 {
            public function setConnection($connection)
            {
                $this->_connection = $connection;
                $this->_temp['pop3timestamp'] = '<1@example.com>';
            }
        };
        $client->setConnection($connection);
        $client->login();
        $loginData = $connection->lastWord();
        $client->logout();

        $this->assertNotLogged($loginData, $log);
    }

    private function assertNotLogged($loginData, $log): void
    {
        $log = stream_get_contents($log, -1, 0);

        $this->assertStringNotContainsString($loginData, $log);
        $this->assertStringContainsString('(username: user)]', $log);
    }
}
