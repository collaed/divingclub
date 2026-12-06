<?php

/**
 * Human-readable labels for cotisation category / insurance option codes
 * parsed from bank communication text — see
 * LedgerClassificationService::deriveCotisationDetails()/parseCotisationText().
 * Fee amounts and bank/payment details are not configured here: fees are
 * computed per season from the database (seasons.fee_taper_tiers,
 * membership_fee_components, FeeCalculationService); the club's own
 * IBAN/BIC/beneficiary are env-driven (config/club.php) or admin-settings-
 * driven, not hardcoded in a committed file.
 */

return [
    'cep' => [
        'fonctionnaire' => ['label' => 'Cotisation CEP fonctionnaire (18+)'],
        'externe' => ['label' => 'Cotisation CEP externe (18+)'],
        'jeune16' => ['label' => 'Cotisation jeune (16-17 ans)'],
        'jeune' => ['label' => 'Cotisation jeune (12-15 ans)'],
        'enfant' => ['label' => 'Cotisation enfant (<12 ans)'],
        'sympathisant' => ['label' => 'Cotisation sympathisant'],
    ],

    'insurance' => [
        'loisir1' => ['label' => 'Assurance Loisir 1'],
        'loisir1top' => ['label' => 'Assurance Loisir 1 Top'],
        'loisir2' => ['label' => 'Assurance Loisir 2'],
        'loisir2top' => ['label' => 'Assurance Loisir 2 Top'],
        'loisir3' => ['label' => 'Assurance Loisir 3'],
        'loisir3top' => ['label' => 'Assurance Loisir 3 Top'],
        'none' => ['label' => "Pas d'assurance individuelle"],
    ],
];
