<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\PassportClient;
use Illuminate\Console\Command;
use Laravel\Passport\ClientRepository;

class CreateCompany extends Command
{
    protected $signature = 'company:create {name : The name of the company}';

    protected $description = 'Create a new company with OAuth client credentials';

    public function handle(ClientRepository $clientRepository): int
    {
        $name = $this->argument('name');

        $company = Company::create([
            'name' => $name,
            'status' => 'active',
        ]);

        $client = $clientRepository->createClientCredentialsGrantClient("{$name} API Client");

        PassportClient::where('id', $client->id)->update([
            'company_id' => $company->id,
        ]);

        $this->info('Company created successfully!');
        $this->newLine();
        $this->table(
            ['Field', 'Value'],
            [
                ['Company ID', $company->id],
                ['Company Name', $company->name],
                ['Client ID', $client->id],
                ['Client Secret', $client->plainSecret],
            ]
        );
        $this->newLine();
        $this->warn('Save the Client Secret — it will not be shown again if secret hashing is enabled.');

        return self::SUCCESS;
    }
}
