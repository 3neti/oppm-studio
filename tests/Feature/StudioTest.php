<?php

use Inertia\Testing\AssertableInertia as Assert;

it('draws the Day 3 sample with readable SVG primitives for local guests', function (): void {
    $this->withoutVite()->get(route('studio'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Studio')
        ->where('paper', [0, 0, 841.8, 595.2])
        ->where('tasks', 22)->where('objectives', 6)->where('days', 21)
        ->has('rows', 22)->has('groups', 6)->has('roles', 6)
        ->where('rows.11.title', 'Build and qualify one ACM pilot kit')
        ->where('rows.11.start_month', 5)->where('rows.11.end_month', 10)
        ->where('rows.11.raci.CE', 'A')
        ->where('rows.11.key_results', ['G3', 'G5', 'G6'])
        ->where('rows.12.completed_months', [2, 3])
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

it('recalculates task and PDF progress for the session and resets to the Day 3 sample', function (): void {
    $this->withoutVite();
    $marker = function (string $kind, int|string $marker, bool $complete = true): void {
        $this->patch(route('studio.progress'), ['task' => 12, 'kind' => $kind, 'marker' => $marker, 'complete' => $complete])
            ->assertSessionHasNoErrors()->assertRedirect(route('studio'));
    };
    $summary = function (string $expected): void {
        $pdf = $this->get(route('studio.pdf'))->assertOk()->getContent();
        $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);
        expect(str_replace("\0", '', $page))->toContain($expected);
    };
    $marker('day', 5);
    $marker('day', 5);
    $this->patch(route('studio.progress'), ['task' => 12, 'kind' => 'objective', 'marker' => 'G3', 'complete' => true])->assertSessionHasErrors('kind');
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('edited', true)->where('rows.11.completed_months', [5])
        ->where('rows.11.completed_key_results', []));
    foreach (range(6, 9) as $day) {
        $marker('day', $day);
    }

    $summary('3 of 22 tasks complete, 10 in progress, 9 pending');
    $marker('day', 10);
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.11.completed_key_results', ['G3', 'G5', 'G6']));
    $summary('4 of 22 tasks complete, 9 in progress, 9 pending');
    $marker('day', 7, false);
    $summary('3 of 22 tasks complete, 10 in progress, 9 pending');

    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.11.completed_months', [5, 6, 8, 9, 10])->where('rows.11.completed_key_results', [])->where('rows.11.key_results', ['G3', 'G5', 'G6']));
    $this->delete(route('studio.reset'))->assertRedirect(route('studio'));
    $summary('3 of 22 tasks complete, 9 in progress, 10 pending');
});

it('rejects markers outside the task plan', function (int $task, string $kind, int|string $marker): void {
    $this->patch(route('studio.progress'), compact('task', 'kind', 'marker') + ['complete' => true])
        ->assertRedirect()->assertSessionHasErrors('marker');
})->with([[12, 'day', 4], [12, 'day', 11], [12, 'objective', 'G1'], [23, 'day', 1]]);

it('fills a prefix without clearing later work and derives every objective on completion', function (): void {
    $this->withoutVite();
    $update = function (int $marker, array $options = []): void {
        $this->patch(route('studio.progress'), $options + ['task' => 12, 'kind' => 'day', 'marker' => $marker, 'complete' => true])
            ->assertSessionHasNoErrors()->assertRedirect(route('studio'));
    };
    $check = function (array $days, array $objectives = []): void {
        $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
            ->where('rows.11.completed_months', $days)
            ->where('rows.11.completed_key_results', $objectives)
            ->where('rows.12.completed_months', [2, 3]));
    };
    $update(9);
    $update(7, ['scope' => 'through']);
    $update(7, ['scope' => 'through']);
    $check([5, 6, 7, 9]);
    $update(7, ['scope' => 'entire']);
    $check(range(5, 10), ['G3', 'G5', 'G6']);
    $update(6, ['complete' => false]);
    $check([5, 7, 8, 9, 10]);
    $update(7, ['scope' => 'through']);
    $check(range(5, 10), ['G3', 'G5', 'G6']);
});

it('rejects unsupported progress ranges', function (string $scope, bool|int $complete): void {
    $this->patch(route('studio.progress'), ['task' => 12, 'kind' => 'day', 'marker' => 7, 'complete' => $complete, 'scope' => $scope])
        ->assertSessionHasErrors('scope');
})->with([['through', false], ['entire', false], ['entire', 0], ['unknown', true]]);

it('undoes and redoes each bulk edit as one step with derived circles and PDF counts', function (): void {
    $this->withoutVite();
    $change = function (string $scope): void {
        $this->patch(route('studio.progress'), ['task' => 12, 'kind' => 'day', 'marker' => 7, 'complete' => true, 'scope' => $scope])->assertSessionHasNoErrors();
    };
    $check = function (array $days, bool $canUndo, bool $canRedo): void {
        $complete = count($days) === 6;
        $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
            ->where('rows.11.completed_months', $days)
            ->where('rows.11.completed_key_results', $complete ? ['G3', 'G5', 'G6'] : [])
            ->where('undoLabel', fn ($label): bool => (bool) $label === $canUndo)
            ->where('redoLabel', fn ($label): bool => (bool) $label === $canRedo));
        $pdf = $this->get(route('studio.pdf'))->getContent();
        $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);
        expect(str_replace("\0", '', $page))->toContain(($complete ? 4 : 3).' of 22 tasks complete');
    };
    $change('through');
    $change('entire');
    $change('entire');
    $this->post(route('studio.undo'))->assertRedirect(route('studio'));
    $check([5, 6, 7], true, true);
    $this->post(route('studio.undo'));
    $check([], false, true);
    $this->post(route('studio.redo'));
    $check([5, 6, 7], true, true);
    $this->post(route('studio.redo'));
    $check(range(5, 10), true, false);
    $this->post(route('studio.undo'));
    $this->patch(route('studio.progress'), ['task' => 12, 'kind' => 'day', 'marker' => 6, 'complete' => false]);
    $this->post(route('studio.redo'));
    $check([5, 7], true, false);
    $this->post(route('studio.undo'));
    $this->delete(route('studio.reset'));
    $check([],false,false);
});
