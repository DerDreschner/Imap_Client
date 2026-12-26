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

namespace Horde\Imap\Client\Test\Stub;

use Closure;
use Horde_Imap_Client_Base_Debug;
use LogicException;

/**
 * Connects a connection class to a scripted server on a local socket.
 */
trait ScriptedServer
{
    /** @var array */
    private $responses;

    /** @var resource */
    private $server;

    /**
     * @param array $responses  Lines sent by the server. A closure gets the
     *                          last word sent by the client and returns the
     *                          line.
     * @param resource $log     Debug log.
     */
    public function __construct(array $responses, $log)
    {
        $this->responses = $responses;
        [$this->_stream, $this->server] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        stream_set_blocking($this->server, false);
        $this->_connected = true;
        $this->_params = ['debug' => new Horde_Imap_Client_Base_Debug($log)];
    }

    public function read($size = null)
    {
        if (!$this->responses) {
            throw new LogicException('No scripted server response left.');
        }

        $response = array_shift($this->responses);
        if ($response instanceof Closure) {
            $response = $response($this->lastWord());
        }
        fwrite($this->server, $response . "\r\n");

        return parent::read($size);
    }

    /**
     * Returns the last word the client has sent since the previous call.
     */
    public function lastWord()
    {
        $words = preg_split('/\s+/', rtrim(stream_get_contents($this->server)));

        return end($words);
    }
}
