<?php

declare(strict_types=1);

namespace Honkio\Laravel\Tests;

use Honkio\Laravel\Facades\Honkio as HonkioFacade;

/** Secure messages through the facade: the PHP SDK's secureMessages resource. */
class SecureMessagesFacadeTest extends TestCase
{
    public function test_the_facade_sends_and_reads_secure_messages(): void
    {
        $sent = ['id' => 'sm_1', 'status' => 'sent'];
        $this->fakeApi($this->apiJson($sent), $this->apiJson(['body' => 'Hi', 'files' => []]), $this->apiJson($sent));

        $body = ['to' => '+14165550123', 'from' => '+14165550100', 'body' => 'Hi'];
        $this->assertSame($sent, HonkioFacade::secureMessages()->send($body, 'sm-1'));
        HonkioFacade::secureMessages()->content('sm_1');
        HonkioFacade::secureMessages()->revoke('sm_1');

        $this->assertSame('POST', $this->history[0]['request']->getMethod());
        $this->assertSame('/v1/secure-messages', $this->history[0]['request']->getUri()->getPath());
        $this->assertSame('sm-1', $this->history[0]['request']->getHeaderLine('Idempotency-Key'));
        $this->assertSame($body, $this->sentBody(0));
        $this->assertSame('/v1/secure-messages/sm_1/content', $this->history[1]['request']->getUri()->getPath());
        $this->assertSame('/v1/secure-messages/sm_1/revoke', $this->history[2]['request']->getUri()->getPath());
    }
}
