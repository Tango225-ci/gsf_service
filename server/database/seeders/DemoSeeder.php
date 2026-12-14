<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\ClientProfile;
use App\Models\Employee;
use App\Models\Partner;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Seeder;

/**
 * Données de démonstration, reprises des maquettes. Développement uniquement (APP_ENV=local).
 * Mot de passe de tous les comptes du personnel : gsf-demo (back-office sur /admin),
 * puis le code de double authentification (clé TWO_FACTOR_SECRET).
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'gsf-demo';

    /**
     * Clé de double authentification commune aux comptes de démonstration du back-office :
     * à saisir une fois dans Google Authenticator (« saisir une clé de configuration »).
     * Elle reste la même après chaque `migrate:fresh --seed`.
     */
    public const TWO_FACTOR_SECRET = 'GSFDEMOBACKOFFICEGSFDEMOBACKOFFI';

    public function run(): void
    {
        $sejour = ServiceCategory::query()->where('name', 'Séjour et mobilité')->value('id');
        $demarches = ServiceCategory::query()->where('name', 'Démarches administratives')->value('id');
        $foncier = ServiceCategory::query()->where('name', 'Foncier')->value('id');
        $zone = fn (string $nom): string => Zone::query()->where('name', $nom)->value('id');

        // Équipe GSF
        $this->employe('Admin', 'GSF', 'admin@gsf.test', '+2250700000001', Role::Admin, 'Administrateur');
        $this->employe('Koffi', 'N.', 'manager@gsf.test', '+2250700000002', Role::Manager, 'Manager');
        $this->employe('Mariam', 'C.', 'coordinateur@gsf.test', '+2250700000010', Role::Coordinator, 'Coordinatrice');
        $this->employe('Yao', 'K.', 'yao@gsf.test', '+2250700000011', Role::Agent, 'Agent', [$sejour, $demarches], [$zone('Abidjan · Cocody'), $zone('Abidjan · Plateau')]);
        $this->employe('Awa', 'D.', 'awa.d@gsf.test', '+2250700000012', Role::Agent, 'Agent', [$sejour, $demarches], [$zone('Abidjan · Marcory'), $zone('Abidjan · Yopougon')]);
        $this->employe('Didier', 'K.', 'didier@gsf.test', '+2250700000013', Role::Agent, 'Géomètre', [$foncier], [$zone('Bingerville'), $zone('Grand-Bassam')]);
        $this->employe('Awa', 'S.', 'awa.s@gsf.test', '+2250700000014', Role::Agent, 'Géomètre', [$foncier], [$zone('Abidjan · Yopougon'), $zone('Anyama')]);

        // Clients
        $this->client('Aïcha', 'Koné', 'aicha@client.test', '+33612345678', 'France', 'Paris');
        $diallo = $this->client('Moussa', 'Diallo', 'diallo@client.test', '+33698765432', 'France', 'Paris');
        $this->client('Mamadou', 'Traoré', 'traore@client.test', '+15145550123', 'Canada', 'Montréal', 'CAD');

        $diallo->assets()->create([
            'zone_id' => $zone('Bingerville'), 'type' => 'land', 'label' => 'Mon terrain de Bingerville',
            'lot_number' => '112', 'area_m2' => 500, 'title_type' => 'allocation_letter',
        ]);

        // Partenaires
        $bamba = Partner::query()->create(['type' => 'property_owner', 'name' => 'M. Bamba', 'phone' => '+225 07 00 00 00 01']);
        $bamba->properties()->create([
            'zone_id' => $zone('Abidjan · Cocody'), 'name' => 'Villa Riviera 3', 'bedrooms' => 3, 'capacity' => 6,
            'amenities' => ['Climatisation', 'Groupe électrogène', 'Gardien'],
            'partner_price_per_night' => 42000, 'client_price_per_night' => 55000,
        ]);
        $loueur = Partner::query()->create(['type' => 'vehicle_renter', 'name' => 'Abidjan Auto Location', 'phone' => '+225 07 00 00 00 02']);
        $loueur->vehicles()->create([
            'model' => 'Toyota RAV4', 'category' => 'SUV', 'seats' => 5, 'driver_available' => true,
            'partner_price_per_day' => 25000, 'client_price_per_day' => 35000, 'driver_price_per_day' => 15000,
        ]);
    }

    /**
     * @param  list<string>  $competences
     * @param  list<string>  $zones
     */
    private function employe(string $prenom, string $nom, string $email, string $telephone, Role $role, string $poste, array $competences = [], array $zones = []): Employee
    {
        $user = User::factory()->create([
            'first_name' => $prenom, 'last_name' => $nom, 'email' => $email, 'phone' => $telephone, 'password' => self::PASSWORD,
        ]);
        $user->assignRole($role->value);
        if (in_array($role, Role::backOffice(), true)) {
            $user->saveAppAuthenticationSecret(self::TWO_FACTOR_SECRET);
        }
        $employe = $user->employee()->create(['job_title' => $poste]);
        $employe->skills()->sync($competences);
        $employe->zones()->sync($zones);

        return $employe;
    }

    private function client(string $prenom, string $nom, string $email, string $telephone, string $pays, string $ville, string $devise = 'EUR'): ClientProfile
    {
        $user = User::factory()->create(['first_name' => $prenom, 'last_name' => $nom, 'email' => $email, 'phone' => $telephone, 'password' => null]);
        $user->assignRole(Role::Client->value);

        return $user->clientProfile()->create(['country_of_residence' => $pays, 'city' => $ville, 'display_currency' => $devise]);
    }
}
