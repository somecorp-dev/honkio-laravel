<?php

declare(strict_types=1);

namespace Honkio\Laravel\Tests;

use GuzzleHttp\Psr7\Response;
use Honkio\Laravel\Facades\Honkio as HonkioFacade;

/** Picture messages through the facade: the PHP SDK's messages and pictureMessages resources. */
class PictureMessagesFacadeTest extends TestCase
{
    public function test_the_facade_sends_downloads_and_switches_picture_messages(): void
    {
        $switches = ['enabled' => true, 'disabled_by_support' => false, 'numbers' => []];
        $this->fakeApi($this->apiJson(['id' => 'msg_1']), new Response(200, [], 'GIF89a'), $this->apiJson($switches), $this->apiJson($switches));

        $body = ['from' => '+14165550100', 'to' => '+16135550123', 'pictures' => [['content' => base64_encode('GIF89a')]]];
        HonkioFacade::messages()->send($body, 'mms-1');
        $this->assertSame('GIF89a', HonkioFacade::messages()->picture('msg_1', 0));
        $this->assertSame($switches, HonkioFacade::pictureMessages()->update(['enabled' => true]));
        HonkioFacade::pictureMessages()->updateNumber('pn_1', ['enabled' => true]);

        $this->assertSame($body, $this->sentBody(0));
        $this->assertSame('mms-1', $this->history[0]['request']->getHeaderLine('Idempotency-Key'));
        $this->assertSame('/v1/messages/msg_1/pictures/0', $this->history[1]['request']->getUri()->getPath());
        $this->assertSame('/v1/picture-messages', $this->history[2]['request']->getUri()->getPath());
        $this->assertSame('/v1/picture-messages/numbers/pn_1', $this->history[3]['request']->getUri()->getPath());
        $this->assertSame(['enabled' => true], $this->sentBody(3));
    }
}
