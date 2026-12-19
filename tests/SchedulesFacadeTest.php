<?php

declare(strict_types=1);

namespace Honkio\Laravel\Tests;

use GuzzleHttp\Psr7\Response;
use Honkio\Laravel\Facades\Honkio as HonkioFacade;

/** Recurring schedules through the facade: the PHP SDK's schedules resource. */
class SchedulesFacadeTest extends TestCase
{
    public function test_the_facade_creates_and_lists_schedules(): void
    {
        $created = ['id' => 'sch_1', 'status' => 'active'];
        $this->fakeApi($this->apiJson($created, 201), $this->apiJson(['data' => [$created], 'has_more' => false, 'next_cursor' => null]));

        $body = [
            'name' => 'Weekly reminder',
            'rule' => ['cron' => '0 9 * * 1'],
            'timezone' => 'America/Toronto',
            'target' => ['sms' => ['from' => '+14165550199', 'to' => '+14165550100', 'body' => 'Reminder']],
        ];
        $this->assertSame($created, HonkioFacade::schedules()->create($body));
        HonkioFacade::schedules()->list(['status' => 'active']);

        $this->assertSame('POST', $this->history[0]['request']->getMethod());
        $this->assertSame('/v1/schedules', $this->history[0]['request']->getUri()->getPath());
        $this->assertSame($body, $this->sentBody(0));
        $this->assertSame('/v1/schedules', $this->history[1]['request']->getUri()->getPath());
        $this->assertSame('status=active', $this->history[1]['request']->getUri()->getQuery());
    }

    public function test_the_facade_pauses_resumes_and_deletes_a_schedule(): void
    {
        $this->fakeApi($this->apiJson(['id' => 'sch_1']), $this->apiJson(['id' => 'sch_1']), new Response(204));

        HonkioFacade::schedules()->pause('sch_1');
        HonkioFacade::schedules()->resume('sch_1');
        $this->assertNull(HonkioFacade::schedules()->delete('sch_1'));

        $this->assertSame('/v1/schedules/sch_1/pause', $this->history[0]['request']->getUri()->getPath());
        $this->assertSame('/v1/schedules/sch_1/resume', $this->history[1]['request']->getUri()->getPath());
        $this->assertSame('DELETE', $this->history[2]['request']->getMethod());
    }
}
