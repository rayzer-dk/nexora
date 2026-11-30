<?php

declare(strict_types=1);

namespace Commerce\Modules\Forum\Application;

use Commerce\Core\Configuration\SystemSettingStore;

final readonly class ForumExperience
{
    public const THEMES = ['community','classic','compact'];
    public const RANKS = ['newbie'=>0,'member'=>5,'active'=>30,'expert'=>120,'veteran'=>400];
    public const ACTIONS = ['topic','reply','react','message'];

    public function __construct(private SystemSettingStore $store, private ForumEngagementService $engagement)
    {
    }

    /** @return array{theme:string,show_stats:bool,show_online:bool,interval:int,rights:array<string,string>} */
    public function all(int $storeId): array
    {
        return self::normalize($this->store->getArray('forum.experience.' . $storeId) ?? []);
    }

    /** @param array<string,mixed> $raw
     * @return array{theme:string,show_stats:bool,show_online:bool,interval:int,rights:array<string,string>} */
    public static function normalize(array $raw): array
    {
        $theme = $raw['theme'] ?? 'community';
        $interval = (int)($raw['interval'] ?? 15);
        $rights = [];
        foreach (self::ACTIONS as $action) {
            $rank = is_array($raw['rights'] ?? null) ? ($raw['rights'][$action] ?? 'newbie') : 'newbie';
            $rights[$action] = is_string($rank) && array_key_exists($rank,self::RANKS) ? $rank : 'newbie';
        }
        return ['theme'=>is_string($theme) && in_array($theme,self::THEMES,true) ? $theme : 'community','show_stats'=>!isset($raw['show_stats']) || (bool)$raw['show_stats'],'show_online'=>!isset($raw['show_online']) || (bool)$raw['show_online'],'interval'=>in_array($interval,[15,30,60],true) ? $interval : 15,'rights'=>$rights];
    }

    /** @param array<string,mixed> $raw */
    public function save(int $storeId,array $raw): bool
    {
        return $this->store->setArray('forum.experience.' . $storeId,self::normalize($raw));
    }

    public function allowed(int $storeId,int $customerId,string $action): bool
    {
        if (!in_array($action,self::ACTIONS,true)) {
            return false;
        }
        $minimum = self::RANKS[$this->all($storeId)['rights'][$action]];
        if ($minimum === 0) {
            return true;
        }
        $card = $this->engagement->memberCards($storeId,[$customerId])[$customerId];
        return $card['points'] >= $minimum;
    }

    /** @return array<string,bool> */
    public function rights(int $storeId,?int $customerId): array
    {
        $config = $this->all($storeId);
        $requiresRank = array_filter($config['rights'],static fn (string $rank): bool => $rank !== 'newbie') !== [];
        $points = $customerId === null ? -1 : ($requiresRank ? $this->engagement->memberCards($storeId,[$customerId])[$customerId]['points'] : 0);
        $result = [];
        foreach (self::ACTIONS as $action) {
            $result[$action] = $points >= self::RANKS[$config['rights'][$action]];
        }
        return $result;
    }
}
