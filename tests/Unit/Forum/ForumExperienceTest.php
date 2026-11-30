<?php

declare(strict_types=1);

namespace Commerce\Tests\Unit\Forum;

use Commerce\Modules\Forum\Application\ForumExperience;
use PHPUnit\Framework\TestCase;

final class ForumExperienceTest extends TestCase
{
    public function testDefaultsDoNotRestrictExistingMembers(): void
    {
        $config = ForumExperience::normalize([]);
        self::assertSame('community',$config['theme']);
        self::assertSame(['topic'=>'newbie','reply'=>'newbie','react'=>'newbie','message'=>'newbie'],$config['rights']);
        self::assertSame(15,$config['interval']);
    }

    public function testSettingsAreWhitelisted(): void
    {
        $config = ForumExperience::normalize(['theme'=>'classic','interval'=>30,'show_online'=>0,'rights'=>['topic'=>'expert','reply'=>'root']]);
        self::assertSame('classic',$config['theme']);
        self::assertSame('expert',$config['rights']['topic']);
        self::assertSame('newbie',$config['rights']['reply']);
        self::assertFalse($config['show_online']);
        self::assertSame(30,$config['interval']);
    }
}
