<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Utilitaires monétaires basés exclusivement sur BCMath.
 *
 * Politique monétaire unique de l'application :
 *  - échelle publique : 2 décimales (DECIMAL(12,2) en base, soit ±999 999 999 9.99) ;
 *  - arrondi commercial (half-up, loin de zéro) appliqué une seule fois, au
 *    moment de la normalisation ou du retour à l'échelle publique ;
 *  - calculs intermédiaires (multiplication, division) menés à une échelle
 *    supérieure pour ne pas tronquer avant l'arrondi final ;
 *  - aucune valeur monétaire n'est calculée, comparée ou arrondie en flottant :
 *    tout passe par des chaînes décimales et les fonctions bc*().
 */
final class Money
{
    /** Échelle publique : identique aux colonnes DECIMAL(12, 2). */
    public const SCALE = 2;

    /**
     * Échelle intermédiaire des multiplications/divisions : suffisamment
     * large pour que le produit ou le quotient soit exact avant arrondi.
     */
    private const ECHELLE_INTERMEDIAIRE = 12;

    /**
     * Bornes de sécurité sur l'exposant d'une notation scientifique
     * (largement au-delà de DECIMAL(12,2)).
     */
    private const EXPOSANT_MAX = 30;

    /**
     * Normalise une valeur monétaire en chaîne décimale à 2 chiffres.
     */
    public static function of(mixed $value): string
    {
        return self::arrondir(self::canonique($value));
    }

    /**
     * Somme précise d'une liste de montants (itérable de valeurs brutes).
     *
     * @param  iterable<int|string, mixed>  $values
     */
    public static function sum(iterable $values): string
    {
        $total = '0.00';

        foreach ($values as $value) {
            $total = self::add($total, $value);
        }

        return $total;
    }

    public static function add(string $a, string $b): string
    {
        return bcadd(self::of($a), self::of($b), self::SCALE);
    }

    public static function sub(string $a, string $b): string
    {
        return bcsub(self::of($a), self::of($b), self::SCALE);
    }

    /**
     * Multiplication à l'échelle intermédiaire, arrondie une seule fois.
     */
    public static function mul(string $a, int|string $factor): string
    {
        return self::arrondir(
            bcmul(self::of($a), self::of($factor), self::ECHELLE_INTERMEDIAIRE)
        );
    }

    /**
     * Division à l'échelle intermédiaire, arrondie une seule fois.
     */
    public static function div(string $a, string $b): string
    {
        $diviseur = self::of($b);

        if (bccomp($diviseur, '0', self::SCALE) === 0) {
            throw new InvalidArgumentException('Division monétaire par zéro.');
        }

        return self::arrondir(
            bcdiv(self::of($a), $diviseur, self::ECHELLE_INTERMEDIAIRE)
        );
    }

    public static function max(string $a, string $b): string
    {
        $gauche = self::of($a);
        $droite = self::of($b);

        return bccomp($gauche, $droite, self::SCALE) >= 0 ? $gauche : $droite;
    }

    public static function gt(string $a, string $b): bool
    {
        return bccomp(self::of($a), self::of($b), self::SCALE) === 1;
    }

    public static function gte(string $a, string $b): bool
    {
        return bccomp(self::of($a), self::of($b), self::SCALE) >= 0;
    }

    public static function lt(string $a, string $b): bool
    {
        return bccomp(self::of($a), self::of($b), self::SCALE) === -1;
    }

    /**
     * Traduit une valeur d'entrée en notation décimale simple ("-12.30"),
     * sans aucune opération arithmétique.
     */
    private static function canonique(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '0';
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_string($value)) {
            return self::depuisChaine($value);
        }

        // Dernier cas numérique possible : les flottants décodés depuis le
        // JSON des requêtes (bcmath ne sait pas les manipuler directement).
        if (is_numeric($value)) {
            return self::depuisFlottant($value);
        }

        throw new InvalidArgumentException('La valeur monétaire fournie est invalide.');
    }

    private static function depuisChaine(string $value): string
    {
        $texte = trim($value);

        if ($texte === '' || ! is_numeric($texte)) {
            throw new InvalidArgumentException('La valeur monétaire fournie est invalide.');
        }

        $texte = ltrim($texte, '+');

        if (self::contientExposant($texte)) {
            $texte = self::etendreExposant($texte);
        }

        return $texte;
    }

    /**
     * Un flottant issu du décodage JSON est déjà binaire : impossible de
     * retrouver le texte d'origine. On transcrit uniquement sa représentation
     * décimale la plus courte (fidèle au flottant) via le sérialiseur JSON,
     * puis tout le traitement se fait en chaînes. Aucun cast (float), aucun
     * sprintf(), aucun calcul sur le flottant.
     */
    private static function depuisFlottant(mixed $value): string
    {
        $texte = json_encode($value, JSON_PRESERVE_ZERO_FRACTION);

        if (! is_string($texte)) {
            // NAN / INF ne sont pas sérialisables : montants invalides.
            throw new InvalidArgumentException('La valeur monétaire fournie est invalide.');
        }

        if (self::contientExposant($texte)) {
            $texte = self::etendreExposant($texte);
        }

        if (! is_numeric($texte)) {
            throw new InvalidArgumentException('La valeur monétaire fournie est invalide.');
        }

        return $texte;
    }

    private static function contientExposant(string $texte): bool
    {
        return stripos($texte, 'e') !== false;
    }

    /**
     * Déploie "1.5e3" en "1500" par manipulation de chaînes uniquement.
     */
    private static function etendreExposant(string $valeur): string
    {
        if (! preg_match('/^([+-]?)(\d*)(?:\.(\d*))?[eE]([+-]?\d+)$/', $valeur, $parties)) {
            throw new InvalidArgumentException('La valeur monétaire fournie est invalide.');
        }

        $exposant = (int) $parties[4];

        if (abs($exposant) > self::EXPOSANT_MAX) {
            throw new InvalidArgumentException('La valeur monétaire fournie est invalide.');
        }

        $signe = $parties[1] === '-' ? '-' : '';
        $entier = $parties[2];
        $chiffres = $entier.($parties[3] ?? '');
        $position = strlen($entier) + $exposant;

        if ($position <= 0) {
            $chiffres = str_repeat('0', -$position).$chiffres;
            $position = 0;
        } elseif ($position > strlen($chiffres)) {
            $chiffres = str_pad($chiffres, $position, '0');
        }

        $partieEntiere = substr($chiffres, 0, $position);
        $partieDecimale = substr($chiffres, $position);

        $resultat = ($partieEntiere === '' ? '0' : $partieEntiere)
            .($partieDecimale === '' ? '' : '.'.$partieDecimale);

        return $signe.$resultat;
    }

    /**
     * Arrondi commercial à l'échelle publique : on ajoute un demi-centime
     * puis bcadd tronque à 2 décimales (jamais d'arrondi bancaire implicite).
     * Le demi-centime s'ajoute en valeur absolue : l'arrondi s'éloigne de zéro.
     */
    private static function arrondir(string $valeur): string
    {
        $valeur = ltrim($valeur, '+');

        if ($valeur === '' || $valeur === '-' || $valeur === '.') {
            return '0.00';
        }

        $negatif = str_starts_with($valeur, '-');
        $absolu = $negatif ? substr($valeur, 1) : $valeur;

        $arrondi = bcadd($absolu, '0.'.str_repeat('0', self::SCALE).'5', self::SCALE);

        if (bccomp($arrondi, '0', self::SCALE) === 0) {
            return '0.00';
        }

        return $negatif ? '-'.$arrondi : $arrondi;
    }
}
