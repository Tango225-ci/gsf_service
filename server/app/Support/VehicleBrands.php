<?php

namespace App\Support;

/**
 * Marques de véhicules courantes sur le marché ivoirien, proposées à l'agent dans une liste déroulante
 * quand le véhicule ne vient pas d'un partenaire. « Autre marque » couvre le reste.
 */
class VehicleBrands
{
    public const OTHER = 'Autre marque';

    /** @var list<string> */
    public const ALL = [
        'Toyota', 'Hyundai', 'Kia', 'Suzuki', 'Nissan', 'Mitsubishi', 'Mercedes-Benz', 'BMW', 'Peugeot',
        'Renault', 'Ford', 'Volkswagen', 'Honda', 'Mazda', 'Isuzu', 'Land Rover', 'Lexus',
        'Audi', 'Jeep', 'Chevrolet', 'Citroën', 'Dacia', 'Opel', 'Fiat', 'Changan', 'Geely', 'Chery',
        'JAC', 'Haval', 'GAC', 'BYD', 'Tata', 'Mahindra', self::OTHER,
    ];
}
