<?php

namespace App\Console\Commands;

use App\Models\State;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class SyncStates extends Command
{
    protected $signature = 'states:sync';

    protected $description = 'Synchronize states and union territories from the LGD JSON API';

    public function handle(): int
    {
        $response = Http::timeout(30)
            ->retry(3, 500)
            ->get('https://lgd-json-api.vercel.app/api/states', ['limit' => 100])
            ->throw();

        $states = $response->json('data');
        if (! is_array($states) || count($states) === 0) {
            $this->error('The LGD API returned no state records.');

            return self::FAILURE;
        }

        foreach ($states as $state) {
            State::updateOrCreate(
                ['lgd_code' => (string) $state['code']],
                [
                    'name' => $state['name'],
                    'local_name' => $state['localName'] ?? null,
                    'type' => $state['type'],
                ]
            );
        }

        $this->info(count($states).' states and union territories synchronized.');

        return self::SUCCESS;
    }
}
