<?php

namespace App\Support;

/**
 * Valeurs métier autorisées pour les colonnes "statut" de la base.
 *
 * Les migrations déclarent ces colonnes en VARCHAR(30) (aucune contrainte
 * ENUM en base), le référencement de ces constantes est donc le seul garde-fou.
 */
final class Statuts
{
    // Devis
    public const DEVIS_EN_ATTENTE = 'En attente';

    public const DEVIS_ENVOYE = 'Envoyé';

    public const DEVIS_ACCEPTE = 'Accepté';

    public const DEVIS_REFUSE = 'Refusé';

    public const DEVIS_ANNULE = 'Annulé';

    public const DEVIS_CONVERTI = 'Converti';

    // Factures
    public const FACTURE_EN_ATTENTE = 'En attente';

    public const FACTURE_PARTIELLE = 'Partiellement payée';

    public const FACTURE_PAYEE = 'Payée';

    public const FACTURE_ANNULEE = 'Annulée';

    // Relances
    public const RELANCE_EN_ATTENTE = 'En attente';

    public const RELANCE_ENVOYEE = 'Envoyée';

    public const RELANCE_TRAITEE = 'Traitée';

    public const RELANCE_ANNULEE = 'Annulée';

    public const MODES_PAIEMENT = ['Espèces', 'Virement', 'Carte bancaire', 'Chèque'];

    /** @return array<int, string> */
    public static function devis(): array
    {
        return [
            self::DEVIS_EN_ATTENTE,
            self::DEVIS_ENVOYE,
            self::DEVIS_ACCEPTE,
            self::DEVIS_REFUSE,
            self::DEVIS_ANNULE,
            self::DEVIS_CONVERTI,
        ];
    }

    /** @return array<int, string> */
    public static function devisModifiables(): array
    {
        return [self::DEVIS_EN_ATTENTE];
    }

    /**
     * Transitions de statut autorisées pour un devis.
     * "Converti" n'est jamais atteignable via l'endpoint de statut : il est
     * réservé à la conversion d'un devis en facture.
     *
     * @return array<string, array<int, string>>
     */
    public static function transitionsDevis(): array
    {
        return [
            self::DEVIS_EN_ATTENTE => [self::DEVIS_ENVOYE, self::DEVIS_REFUSE, self::DEVIS_ANNULE],
            self::DEVIS_ENVOYE => [self::DEVIS_ACCEPTE, self::DEVIS_REFUSE, self::DEVIS_ANNULE],
            self::DEVIS_ACCEPTE => [self::DEVIS_ANNULE],
            self::DEVIS_REFUSE => [],
            self::DEVIS_ANNULE => [],
            self::DEVIS_CONVERTI => [],
        ];
    }

    /** @return array<int, string> */
    public static function factures(): array
    {
        return [
            self::FACTURE_EN_ATTENTE,
            self::FACTURE_PARTIELLE,
            self::FACTURE_PAYEE,
            self::FACTURE_ANNULEE,
        ];
    }

    /** @return array<int, string> */
    public static function relances(): array
    {
        return [
            self::RELANCE_EN_ATTENTE,
            self::RELANCE_ENVOYEE,
            self::RELANCE_TRAITEE,
            self::RELANCE_ANNULEE,
        ];
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function transitionsRelance(): array
    {
        return [
            self::RELANCE_EN_ATTENTE => [self::RELANCE_ENVOYEE, self::RELANCE_TRAITEE, self::RELANCE_ANNULEE],
            self::RELANCE_ENVOYEE => [self::RELANCE_TRAITEE, self::RELANCE_ANNULEE],
            self::RELANCE_TRAITEE => [],
            self::RELANCE_ANNULEE => [],
        ];
    }
}
