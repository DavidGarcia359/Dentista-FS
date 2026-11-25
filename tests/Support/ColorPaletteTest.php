<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Support\ColorPalette;
use PHPUnit\Framework\TestCase;

final class ColorPaletteTest extends TestCase
{
    public function testTodosLosEstadosTienenColorDistinto(): void
    {
        $dots = [];

        foreach (array_keys(ColorPalette::STATUSES) as $status) {
            $style = ColorPalette::status($status);
            $this->assertNotSame('', $style['dot']);
            $this->assertNotSame('', $style['badge']);
            $this->assertNotSame('', $style['card']);
            $dots[$status] = $style['dot'];
        }

        $this->assertCount(count(ColorPalette::STATUSES), array_unique($dots));
    }

    public function testDentistasYSillonesAsignanColoresDistintosPorDefecto(): void
    {
        $p1 = ColorPalette::provider(1);
        $p2 = ColorPalette::provider(2);
        $p3 = ColorPalette::provider(3);

        $this->assertNotSame($p1['dot'], $p2['dot']);
        $this->assertNotSame($p2['dot'], $p3['dot']);
        $this->assertNotSame($p1['dot'], $p3['dot']);

        $c1 = ColorPalette::chair(1);
        $c2 = ColorPalette::chair(2);
        $this->assertNotSame($c1['dot'], $c2['dot']);
    }

    public function testColoresPersonalizadosYSerializacion(): void
    {
        $raw = ColorPalette::encodeColorMap([1 => 'pink', 2 => 'teal']);
        $map = ColorPalette::parseColorMap($raw);

        $this->assertSame([1 => 'pink', 2 => 'teal'], $map);
        $this->assertSame('pink', ColorPalette::provider(1, $map)['key']);
        $this->assertSame('teal', ColorPalette::provider(2, $map)['key']);

        // Clave desconocida cae en el color determinista sin fallar.
        $fallback = ColorPalette::provider(1, [1 => 'no_existe']);
        $this->assertSame(ColorPalette::provider(1)['key'], $fallback['key']);

        // Sillón con color personalizado y fallback.
        $chairMap = ColorPalette::parseColorMap(ColorPalette::encodeColorMap([1 => 'emerald']));
        $this->assertSame('emerald', ColorPalette::chair(1, $chairMap)['key']);
        $this->assertSame(ColorPalette::chair(1)['key'], ColorPalette::chair(1, [1 => 'inexistente'])['key']);
    }

    public function testParseColorMapConEntradasInvalidasOVacias(): void
    {
        $this->assertSame([], ColorPalette::parseColorMap(null));
        $this->assertSame([], ColorPalette::parseColorMap(''));
        $this->assertSame([], ColorPalette::parseColorMap('   '));
        $this->assertSame([], ColorPalette::parseColorMap('no-es-json'));
        $this->assertSame([], ColorPalette::parseColorMap('"cadena"'));
        $this->assertSame([2 => 'cyan'], ColorPalette::parseColorMap('{"0":"amber","2":"cyan","3":""}'));
    }
}
