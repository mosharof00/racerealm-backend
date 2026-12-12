<?php

namespace Database\Seeders;

use App\Models\Badge;
use Illuminate\Database\Seeder;

class BadgeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $badges = [
            [
                'title' => 'First Race',
                'icon' => '/images/first-race.png',
                'description' => 'Joined your first official event or race.',
                'sort_number' => 1,
                'trigger_rule' => 'first_event',
                'condition' => ['required_events' => 1],
                'status' => 'active',
            ],
            [
                'title' => 'Speed Demon',
                'icon' => '/images/first-race.png',
                'description' => 'Achieved lightning pace in an activity.',
                'sort_number' => 2,
                'trigger_rule' => 'speed_demon',
                'condition' => ['max_pace' => 4.0],
                'status' => 'active',
            ],
            [
                'title' => '100 Miles',
                'icon' => '/images/first-race.png',
                'description' => 'Reached a total milestone of 100 lifetime miles.',
                'sort_number' => 3,
                'trigger_rule' => 'distance_100_miles',
                'condition' => ['target_miles' => 100],
                'status' => 'active',
            ],
            [
                'title' => 'Early Bird',
                'icon' => '/images/first-race.png',
                'description' => 'Completed a morning run session before 6:00 AM.',
                'sort_number' => 4,
                'trigger_rule' => 'early_bird',
                'condition' => ['before_hour' => 6],
                'status' => 'active',
            ],
            [
                'title' => 'Centurion Runner',
                'icon' => '/images/centurion-runner.png',
                'description' => 'Complete 100 runs.',
                'sort_number' => 5,
                'trigger_rule' => 'runs_100',
                'condition' => ['target_runs' => 100],
                'status' => 'active',
            ],
            [
                'title' => 'Marathon Master',
                'icon' => '/images/first-race.png',
                'description' => 'Completed full marathon distance.',
                'sort_number' => 6,
                'trigger_rule' => 'marathon_finisher',
                'condition' => ['distance_km' => 42.195],
                'status' => 'active',
            ],
            [
                'title' => '5+ Events Creator',
                'icon' => '/images/first-race.png',
                'description' => 'Created 5 or more official events.',
                'sort_number' => 7,
                'trigger_rule' => '5plus_events',
                'condition' => ['required_events' => 5],
                'status' => 'active',
            ],
        ];

        foreach ($badges as $data) {
            Badge::updateOrCreate(
                ['trigger_rule' => $data['trigger_rule']],
                $data
            );
        }
    }
}
