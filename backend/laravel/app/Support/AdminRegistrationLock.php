<?php

namespace App\Support;

use Illuminate\Database\Connection;
use Throwable;

/**
 * Verrou applicatif de l'initialisation de l'administrateur.
 *
 * MySQL : verrou nommé GET_LOCK()/RELEASE_LOCK(). Un verrou nommé appartient
 * à la *session* MySQL (donc au processus PHP qui détient la connexion et non
 * à une transaction) : il est partagé par tous les processus applicatifs qui
 * se connectent au même serveur, il n'est pas libéré par un ROLLBACK et il
 * disparaît automatiquement si la connexion tombe. Il sérialise donc
 * réellement deux requêtes HTTP concurrentes, ce que `SELECT ... FOR UPDATE`
 * ne peut pas faire quand aucune ligne ne correspond.
 *
 * Autres SGBD (SQLite en tests, PostgreSQL en local) : GET_LOCK() n'existe
 * pas. On laisse alors la sérialisation au moteur (SQLite sérialise les
 * écritures) ou au verrou transactionnel applicatif, et acquire() renvoie
 * true ; la vérification d'unicité reste faite dans la transaction.
 */
class AdminRegistrationLock
{
    /** Nom constant et applicatif du verrou (≤ 64 caractères, comme MySQL l'exige). */
    public const NOM = 'gestionpro:initialisation-administrateur';

    /** Délai d'attente maximal, en secondes, avant d'abandonner la prise du verrou. */
    public const TIMEOUT_SECONDES = 10;

    /**
     * Tente de prendre le verrou. Renvoie false si un autre processus le
     * détient au-delà du délai imparti : l'appelant ne doit alors pas créer
     * d'administrateur.
     */
    public function acquire(Connection $connection): bool
    {
        if ($connection->getDriverName() !== 'mysql') {
            return true;
        }

        $resultat = $connection->selectOne(
            'SELECT GET_LOCK(?, ?) AS verrou',
            [self::NOM, self::TIMEOUT_SECONDES]
        );

        // GET_LOCK renvoie 1 (obtenu), 0 (délai dépassé) ou NULL (erreur).
        return (int) ($resultat->verrou ?? 0) === 1;
    }

    /**
     * Libère le verrou. Ne doit jamais masquer l'exception d'origine : on
     * appelle cette méthode depuis un bloc finally.
     */
    public function release(Connection $connection): void
    {
        if ($connection->getDriverName() !== 'mysql') {
            return;
        }

        try {
            $connection->selectOne('SELECT RELEASE_LOCK(?) AS libere', [self::NOM]);
        } catch (Throwable) {
            // Connexion perdue : MySQL libère le verrou avec la session.
        }
    }
}
