<?php

use Inertia\Testing\AssertableInertia as Assert;

it('draws the Day 3 sample with readable SVG primitives for local guests', function (): void {
    $this->withoutVite()->get(route('studio'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Studio')
        ->where('paper', [0, 0, 841.8, 595.2])
        ->where('tasks', 22)->where('objectives', 6)->where('days', 21)
        ->where('elements', function ($elements): bool {
            $items = collect($elements);
            expect($items->pluck('tag')->unique()->sort()->values()->all())->toBe(['circle', 'line', 'rect', 'text'])
                ->and($items->pluck('text')->all())->toContain('Day 21', 'Lester Hurtado', 'Immediate attention', 'Risk F', '$50,000');

            $diagonal = $items->first(fn (array $item): bool => $item['tag'] === 'line'
                && $item['attrs']['x1'] === 93 && $item['attrs']['y1'] === 390.75
                && $item['attrs']['x2'] === 350.25 && $item['attrs']['y2'] === 529.5);
            expect($diagonal)->not->toBeNull()
                ->and($items->firstWhere('text', 'Day 21')['attrs']['transform'])->toStartWith('rotate(-90 ');

            return true;
        }));
});

it('serves the matching reference document', function (): void {
    $response = $this->get(route('studio.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF-');
});
