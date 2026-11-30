<?php

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use stdClass;

class MoneyTest extends TestCase
{
    public function test_addition_is_exact(): void
    {
        $this->assertSame('0.30', Money::add('0.10', '0.20'));
        $this->assertSame('0.06', Money::add('0.01', '0.05'));
        $this->assertSame('0.00', Money::add('0.00', '0.00'));
        $this->assertSame('10000000000.00', Money::add('9999999999.99', '0.01'));
    }

    public function test_subtraction_is_exact(): void
    {
        $this->assertSame('50.15', Money::sub('100.25', '50.10'));
        $this->assertSame('0.00', Money::sub('0.30', '0.30'));
        $this->assertSame('-0.10', Money::sub('0.20', '0.30'));
        $this->assertSame('0.01', Money::sub('100.00', '99.99'));
    }

    public function test_multiplication_is_exact(): void
    {
        $this->assertSame('59.97', Money::mul('19.99', 3));
        $this->assertSame('999.99', Money::mul('333.33', 3));
        $this->assertSame('3000.03', Money::mul('1000.01', 3));
        $this->assertSame('2401.00', Money::mul('1200.50', 2));
        $this->assertSame('9999999999.99', Money::mul('9999999999.99', 1));
    }

    public function test_multiplication_uses_intermediate_precision_before_rounding(): void
    {
        // 0.05 x 1.50 = 0.075 : la troncature directe donnerait 0.07,
        // l'arrondi commercial appliqué après calcul exact donne 0.08.
        $this->assertSame('0.08', Money::mul('0.05', '1.5'));
        $this->assertSame('0.03', Money::mul('0.01', 3));
    }

    public function test_division_rounds_half_up_after_intermediate_precision(): void
    {
        $this->assertSame('33.33', Money::div('100.00', '3'));
        $this->assertSame('2.00', Money::div('10.00', '5'));
        $this->assertSame('0.01', Money::div('0.01', '2'));
        $this->assertSame('-33.33', Money::div('-100.00', '3'));
    }

    public function test_division_by_zero_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::div('10.00', '0.00');
    }

    public function test_sum_is_exact(): void
    {
        $this->assertSame('0.30', Money::sum(['0.10', '0.20']));
        $this->assertSame('100.00', Money::sum(['33.33', '33.33', '33.34']));
        $this->assertSame('999.99', Money::sum(['333.33', '333.33', '333.33']));
        $this->assertSame('0.00', Money::sum([]));
        $this->assertSame('1000.00', Money::sum(array_fill(0, 1000, '1.00')));
    }

    public function test_comparisons_are_exact(): void
    {
        $this->assertTrue(Money::gt('100.00', '99.99'));
        $this->assertFalse(Money::gt('99.99', '100.00'));
        $this->assertTrue(Money::lt('99.99', '100.00'));
        $this->assertFalse(Money::lt('100.00', '100.00'));
        $this->assertTrue(Money::gte('100.00', '100.00'));
        $this->assertTrue(Money::gte('100.00', '99.99'));
        $this->assertSame('100.00', Money::max('99.99', '100.00'));
        $this->assertSame('0.02', Money::max('0.02', '0.01'));
        // La comparaison se fait au centime, comme le stockage.
        $this->assertFalse(Money::gt('100.004', '100.00'));
        $this->assertTrue(Money::gte('100.004', '100.00'));
    }

    public function test_amounts_are_normalised_to_two_decimals(): void
    {
        $this->assertSame('0.00', Money::of(null));
        $this->assertSame('0.00', Money::of(''));
        $this->assertSame('1250.00', Money::of(1250));
        $this->assertSame('1250.40', Money::of('1250.4'));
        $this->assertSame('-12.30', Money::of('-12.3'));
        $this->assertSame('99.90', Money::of('99.9'));
        $this->assertSame('0.50', Money::of('.5'));
        $this->assertSame('1000.00', Money::of('1e3'));
        $this->assertSame('0.00', Money::of('0.0000015'));
    }

    public function test_rounding_policy_is_half_up_and_applied_once(): void
    {
        $this->assertSame('2.68', Money::of('2.675'));
        $this->assertSame('1.01', Money::of('1.005'));
        $this->assertSame('0.01', Money::of('0.005'));
        $this->assertSame('0.00', Money::of('0.0049'));
        $this->assertSame('1.00', Money::of('0.995'));
        $this->assertSame('-0.01', Money::of('-0.005'));
        $this->assertSame('0.00', Money::of('-0.004'));
        $this->assertSame('0.00', Money::of('-0.00'));
    }

    public function test_large_amounts_remain_accurate(): void
    {
        $this->assertSame('9999999999.99', Money::of('9999999999.99'));
        $this->assertSame('10000000000.00', Money::add('9999999999.99', '0.01'));
        $this->assertSame('9999999999.98', Money::mul('4999999999.99', 2));
        $this->assertSame('5000000000.00', Money::div('9999999999.99', '2'));
        $this->assertTrue(Money::gt('9999999999.99', '9999999999.98'));
    }

    public function test_float_inputs_are_transcribed_without_arithmetic(): void
    {
        // Les flottants viennent du décodage JSON des requêtes : ils sont
        // transcrits en décimale la plus courte puis traités en bcmath.
        $this->assertSame('2.68', Money::of(2.675));
        $this->assertSame('0.30', Money::of(0.1 + 0.2));
        $this->assertSame('1250.00', Money::of(1250.0));
        $this->assertSame('400.01', Money::of(400.005));
        $this->assertSame('0.90', Money::mul(Money::of(0.1 + 0.2), 3));
    }

    public function test_invalid_monetary_inputs_are_rejected(): void
    {
        $invalides = [
            'abc',
            '12abc',
            '1,50',
            '12.34.56',
            '1e999',
            [],
            true,
            new stdClass,
            NAN,
            INF,
        ];

        foreach ($invalides as $valeur) {
            try {
                Money::of($valeur);
                $this->fail('Une valeur monétaire invalide a été acceptée : '.get_debug_type($valeur));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_bcmath_is_loaded_and_declared_in_composer(): void
    {
        $this->assertTrue(extension_loaded('bcmath'), "L'extension BCMath doit être activée.");

        $composer = json_decode(
            (string) file_get_contents(dirname(__DIR__, 2).'/composer.json'),
            true
        );

        $this->assertIsArray($composer);
        $this->assertArrayHasKey('ext-bcmath', $composer['require']);
    }
}
