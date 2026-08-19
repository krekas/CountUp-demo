<?php

namespace Database\Seeders;

use App\Models\Supplier;
use Illuminate\Database\Seeder;

class SupplierSeeder extends Seeder
{
    /**
     * @var array<int, array<string, mixed>>
     */
    private const SUPPLIERS = [
        [
            'name' => 'Aquatech Distribution Pty Ltd',
            'contact_name' => 'Greg Mullins',
            'email' => 'orders@aquatechdist.com.au',
            'phone' => '02 9634 8811',
            'address_line_1' => '14 Kellaway Place',
            'suburb' => 'Wetherill Park',
            'state' => 'NSW',
            'postcode' => '2164',
            'account_reference' => 'AQUA-1042',
            'default_lead_time_days' => 5,
            'is_active' => true,
        ],
        [
            'name' => 'Southern Cross Pool Supplies',
            'contact_name' => 'Dana Petrov',
            'email' => 'sales@scpoolsupplies.com.au',
            'phone' => '03 9553 2200',
            'address_line_1' => '8 Redwood Drive',
            'suburb' => 'Dingley Village',
            'state' => 'VIC',
            'postcode' => '3172',
            'account_reference' => 'SCPS-0088',
            'default_lead_time_days' => 7,
            'is_active' => true,
        ],
        [
            'name' => 'Reef Pool Technologies',
            'contact_name' => 'Nadia Okafor',
            'email' => 'purchasing@reefpooltech.com.au',
            'phone' => '07 3277 4190',
            'address_line_1' => '32 Kingsford Smith Drive',
            'suburb' => 'Eagle Farm',
            'state' => 'QLD',
            'postcode' => '4009',
            'account_reference' => 'REEF-2277',
            'default_lead_time_days' => 3,
            'is_active' => true,
        ],
        [
            'name' => 'Blue Horizon Chemicals',
            'contact_name' => 'Peter Vasilakis',
            'email' => 'orders@bluehorizonchem.com.au',
            'phone' => '08 8345 6677',
            'address_line_1' => '5 Reliance Road',
            'suburb' => 'Wingfield',
            'state' => 'SA',
            'postcode' => '5013',
            'account_reference' => 'BHC-5510',
            'default_lead_time_days' => 2,
            'notes' => 'Dangerous goods deliveries require a signed manifest on arrival.',
            'is_active' => true,
        ],
        [
            'name' => 'Westcoast Filtration Group',
            'contact_name' => 'Simone Beattie',
            'email' => 'orders@westcoastfiltration.com.au',
            'phone' => '08 9455 1200',
            'address_line_1' => '110 Bannister Road',
            'suburb' => 'Canning Vale',
            'state' => 'WA',
            'postcode' => '6155',
            'account_reference' => 'WCF-3390',
            'default_lead_time_days' => 12,
            'is_active' => true,
        ],
        [
            'name' => 'Coral Bay Equipment Imports',
            'contact_name' => 'Hamish Doyle',
            'email' => 'admin@coralbayimports.com.au',
            'phone' => '02 4225 7788',
            'address_line_1' => '19 Investigator Drive',
            'address_line_2' => 'Unit 4',
            'suburb' => 'Unanderra',
            'state' => 'NSW',
            'postcode' => '2526',
            'account_reference' => 'CBEI-7712',
            'default_lead_time_days' => 35,
            'notes' => 'Container shipments from overseas; long lead times are normal.',
            'is_active' => true,
        ],
        [
            'name' => 'Hydroflow Spare Parts',
            'contact_name' => 'Elena Rossi',
            'email' => 'parts@hydroflowparts.com.au',
            'phone' => '03 6224 3311',
            'address_line_1' => '27 Gormanston Road',
            'suburb' => 'Moonah',
            'state' => 'TAS',
            'postcode' => '7009',
            'account_reference' => 'HFSP-0429',
            'default_lead_time_days' => 4,
            'is_active' => true,
        ],
        [
            'name' => 'Sunline Solar Heating',
            'contact_name' => 'Braden Whitcombe',
            'email' => 'sales@sunlinesolar.com.au',
            'phone' => '07 5522 9040',
            'address_line_1' => '3 Kortum Drive',
            'suburb' => 'Burleigh Heads',
            'state' => 'QLD',
            'postcode' => '4220',
            'account_reference' => 'SUN-6601',
            'default_lead_time_days' => 14,
            'is_active' => true,
        ],
        [
            'name' => 'Territory Pool Wholesale',
            'contact_name' => 'Jodie Nakamura',
            'email' => 'orders@territorypoolwholesale.com.au',
            'phone' => '08 8947 5522',
            'address_line_1' => '41 Winnellie Road',
            'suburb' => 'Winnellie',
            'state' => 'NT',
            'postcode' => '0820',
            'account_reference' => 'TPW-1180',
            'default_lead_time_days' => 9,
            'is_active' => true,
        ],
        [
            'name' => 'Capital Aquatics Trade',
            'contact_name' => 'Rohan Mistry',
            'email' => 'trade@capitalaquatics.com.au',
            'phone' => '02 6280 1144',
            'address_line_1' => '6 Kembla Street',
            'suburb' => 'Fyshwick',
            'state' => 'ACT',
            'postcode' => '2609',
            'account_reference' => 'CAT-9034',
            'default_lead_time_days' => 6,
            'is_active' => true,
        ],
        [
            'name' => 'Pacific Pool Imports (Ceased Trading)',
            'contact_name' => 'Gary Fenwick',
            'email' => 'gary@pacificpoolimports.com.au',
            'phone' => '02 9111 2233',
            'address_line_1' => '77 Parramatta Road',
            'suburb' => 'Auburn',
            'state' => 'NSW',
            'postcode' => '2144',
            'account_reference' => 'PPI-0001',
            'default_lead_time_days' => 21,
            'notes' => 'Ceased trading in March. Do not raise new purchase orders.',
            'is_active' => false,
        ],
    ];

    public function run(): void
    {
        foreach (self::SUPPLIERS as $supplier) {
            Supplier::query()->updateOrCreate(
                ['name' => $supplier['name']],
                [...$supplier, 'country' => 'Australia'],
            );
        }
    }
}
