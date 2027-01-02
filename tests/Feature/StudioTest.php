<?php

use App\Http\Middleware\RequireStudioPlan;
use App\Services\BoardSnapshot;
use App\Services\ExecutiveNarrative;
use App\Services\OppmYamlLoader;
use App\Services\StudioPlanBuilder;
use Illuminate\Support\Facades\Crypt;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    config(['studio.test_fixture' => resource_path('oppm/fastrac_task_7_partial_progress.yaml')]);
});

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
        $page = pdfPageCommands($pdf);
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
        $page = pdfPageCommands($pdf);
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
    $check([], false, false);
});

it('keeps task edits in sync with the PDF and progress history', function (): void {
    $this->withoutVite();
    $payload = [
        'task' => 12, 'title' => 'Qualify the pilot kit', 'start_month' => 5, 'end_month' => 11,
        'key_results' => ['G1', 'G3'], 'tor_references' => ['Pilot checklist'],
        'raci' => ['INV' => 'I', 'PL' => 'C', 'SE' => 'A', 'DO' => 'R', 'CE' => 'R', 'QD' => 'C'],
    ];
    $this->patch(route('studio.updateTask'), $payload)->assertSessionHasNoErrors()->assertRedirect(route('studio'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.11.title', $payload['title'])->where('rows.11.end_month', 11)
        ->where('rows.11.key_results', ['G1', 'G3'])->where('rows.11.raci.SE', 'A')
        ->where('rows.11.tor_references', ['Pilot checklist']));
    $pdf = $this->get(route('studio.pdf'))->assertOk()->getContent();
    $page = pdfPageCommands($pdf);
    expect(str_replace("\0", '', $page))->toContain('Qualify the pilot kit', 'Pilot checklist');

    $this->patch(route('studio.progress'), ['task' => 12, 'kind' => 'day', 'marker' => 11, 'complete' => true])->assertSessionHasNoErrors();
    foreach ([
        'start_month' => ['end_month' => 10],
        'end_month' => ['end_month' => 22],
        'key_results' => ['key_results' => ['G7']],
        'raci' => ['raci' => ['X' => 'A']],
        'tor_references' => ['tor_references' => ['a', 'b', 'c']],
    ] as $error => $change) {
        $this->patch(route('studio.updateTask'), $change + $payload)->assertSessionHasErrors($error);
    }
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.11.title', $payload['title'])->where('rows.11.completed_months', [11]));
    $this->post(route('studio.undo'));
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.11.title', 'Build and qualify one ACM pilot kit')->where('rows.11.end_month', 10));
    $this->post(route('studio.redo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('rows.11.title', $payload['title']));
});

it('keeps risk edits, forecast and PDF in the same draft history as timeline progress', function (): void {
    $this->withoutVite();
    $this->patch(route('studio.progress'), ['task' => 12, 'kind' => 'day', 'marker' => 5, 'complete' => true])->assertSessionHasNoErrors();
    $risk = [
        'risk' => 3, 'title' => 'Scanner rules clarified', 'status' => 'resolved',
        'target_or_threshold' => 'File the response.', 'summary' => 'QA filed the response.',
        'objective_impact' => ['G1' => 'direct', 'G2' => 'indirect', 'G3' => null],
        'raci' => ['INV' => 'I', 'PL' => 'A', 'SE' => 'R', 'DO' => 'I', 'CE' => null, 'QD' => 'C'],
    ];
    $this->patch(route('studio.updateRisk'), $risk)->assertSessionHasNoErrors()->assertRedirect(route('studio'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('risks.2.status', 'resolved')->where('risks.2.title', $risk['title'])
        ->where('risks.2.objective_impact', ['G1' => 'direct', 'G2' => 'indirect'])
        ->where('risks.2.raci.SE', 'R')->missing('risks.2.raci.CE')
        ->where('risks.2.summary', $risk['summary'])->where('undoLabel', 'Edit Risk C'));
    $pdf = $this->get(route('studio.pdf'))->assertOk()->getContent();
    $page = pdfPageCommands($pdf);
    expect(str_replace("\0", '', $page))->toContain($risk['title'], $risk['summary'], $risk['target_or_threshold']);
    foreach ([
        'status' => ['status' => 'unknown'],
        'risk' => ['risk' => 7],
        'summary' => ['risk' => 2],
        'objective_impact' => ['objective_impact' => ['G7' => 'direct']],
        'objective_impact.G1' => ['objective_impact' => ['G1' => 'invalid']],
        'raci' => ['raci' => ['X' => 'R']],
    ] as $field => $change) {
        $this->patch(route('studio.updateRisk'), $change + $risk)->assertSessionHasErrors($field);
    }
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('risks.2.status', 'immediate')->where('rows.11.completed_months', [5]));
    $this->post(route('studio.redo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('risks.2.status', 'resolved'));
    $this->delete(route('studio.reset'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('risks.2.status', 'immediate')->where('edited', false));
});

it('includes startup cash once and reflects additional receipts in the dashboard and PDF', function (): void {
    $this->withoutVite();
    $measures = [
        ['current' => 50000, 'target' => 50000],
        ['current' => 50000, 'target' => 200000],
        ['current' => 2, 'target' => 10],
        ['current' => 1, 'target' => 3],
    ];
    $this->patch(route('studio.updateDashboard'), compact('measures'))->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.2.current', 2)
        ->where('elements', fn ($items): bool => collect($items)->pluck('text')->contains(fn ($text): bool => str_contains((string) $text, 'Day 1 funding'))));
    $measures[1]['current'] += 25000;
    $this->patch(route('studio.updateDashboard'), compact('measures'))->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.0.current', 50000)->where('dashboard.1.current', 75000)
        ->where('dashboard.1.target', 200000)->where('undoLabel', 'Edit dashboard'));
    $pdf = $this->get(route('studio.pdf'))->assertOk()->getContent();
    $page = pdfPageCommands($pdf);
    expect(str_replace("\0", '', $page))->toContain('$75,000', '37.5%', '$125,000');
    $measures[1]['current'] = 49999;
    $measures[2]['target'] = 0;
    $measures[3]['current'] = 1.5;
    $this->patch(route('studio.updateDashboard'), compact('measures'))
        ->assertSessionHasErrors(['measures.1.current', 'measures.2.target', 'measures.3.current']);
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('dashboard.1.current', 50000)->where('dashboard.2.current', 2));
    $this->post(route('studio.redo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('dashboard.1.current', 75000));
    $this->delete(route('studio.reset'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('dashboard.2.current', 0)->where('edited', false));
});

it('keeps written forecasts alongside live task counts and funding in the page and PDF', function (): void {
    $this->withoutVite();
    foreach (['Progress' => 'Rehearse on Day 20.', 'Startup' => 'Review cash weekly.'] as $heading => $note) {
        $this->patch(route('studio.updateSummary'), compact('heading', 'note'))->assertSessionHasNoErrors();
    }
    $this->patch(route('studio.progress'), ['task' => 12, 'kind' => 'day', 'marker' => 5, 'scope' => 'entire', 'complete' => true])->assertSessionHasNoErrors();
    $this->patch(route('studio.updateDashboard'), ['measures' => [
        ['current' => 50000, 'target' => 50000],
        ['current' => 75000, 'target' => 200000],
        ['current' => 0, 'target' => 10],
        ['current' => 0, 'target' => 3],
    ]])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('summary.0.automatic', fn ($value): bool => str_contains($value, '$125,000'))
        ->where('summary.0.note', 'Review cash weekly.')
        ->where('summary.1.automatic', fn ($value): bool => str_starts_with($value, '4 of 22 tasks complete'))
        ->where('summary.1.note', 'Rehearse on Day 20.'));
    $pdf = $this->get(route('studio.pdf'))->assertOk()->getContent();
    $page = pdfPageCommands($pdf);
    expect(str_replace("\0", '', $page))->toContain('4 of 22 tasks complete', 'Rehearse on Day 20.', 'Review cash weekly.', '$125,000');
    $this->patch(route('studio.updateSummary'), ['heading' => 'Startup', 'note' => ''])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('summary.0.note', ''));
});

it('shares forecast edits with the risk inspector and protects computed fields', function (): void {
    $this->withoutVite();
    $url = route('studio.updateSummary');
    $this->patch($url, ['heading' => 'Risk C', 'note' => 'Review scanner rules.'])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('summary.3.note', 'Review scanner rules.')->where('risks.2.summary', 'Review scanner rules.')
        ->where('risks.2.status', 'immediate'));
    $this->patch($url, ['heading' => 'Risk A', 'note' => 'Unexpected'])->assertSessionHasErrors('heading');
    $this->patch($url, ['heading' => 'Progress', 'note' => '{actions}'])->assertSessionHasErrors('note');
    $this->patch($url, ['heading' => 'Startup', 'note' => str_repeat('a', 41)])->assertSessionHasErrors('note');
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('edited', false));
    $this->post(route('studio.redo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('risks.2.summary', 'Review scanner rules.'));
});

it('edits an objective in the grid and PDF while preserving its links and accomplishments', function (): void {
    $this->withoutVite();
    $url = route('studio.updateObjective');
    $fields = ['id' => 'G3', 'short_label' => 'ACM pilot', 'target' => 'Annex B-2 evidence'];
    $this->patch($url, $fields)->assertSessionHasNoErrors()->assertRedirect(route('studio'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('groups.2.id', 'G3')->where('groups.2.short_label', 'ACM pilot')
        ->where('groups.2.target', 'Annex B-2 evidence')
        ->where('rows.11.key_results', ['G3', 'G5', 'G6'])
        ->where('rows.4.completed_key_results', fn ($ids): bool => collect($ids)->contains('G3'))
        ->where('risks.2.objective_impact.G3', 'direct')
        ->where('undoLabel', 'Edit objective G3'));
    $pdf = $this->get(route('studio.pdf'))->assertOk()->getContent();
    $page = pdfPageCommands($pdf);
    expect(str_replace("\0", '', $page))->toContain('ACM pilot', 'Annex B-2 evidence');
    foreach (['id' => 'G7', 'short_label' => '', 'target' => str_repeat('a', 49)] as $field => $value) {
        $this->patch($url, [$field => $value] + $fields)->assertSessionHasErrors($field);
    }
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('groups.2.short_label', 'ACM DRE demo')->where('edited', false));
    $this->post(route('studio.redo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('groups.2.target', 'Annex B-2 evidence'));
    $this->delete(route('studio.reset'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('groups.2.target', 'Annex B-2'));
});

it('applies role names and both RACI matrices as one undoable edit without changing progress', function (): void {
    $this->withoutVite();
    $plan = app(OppmYamlLoader::class)->load(resource_path('oppm/fastrac_task_7_partial_progress.yaml'));
    $names = array_column($plan->stakeholders(), 'name', 'code');
    $matrix = fn (array $rows): array => array_map(fn (array $row): array => $row['raci'] + array_fill_keys(array_keys($names), null), $rows);
    $tasks = $matrix($plan->initiatives());
    $risks = $matrix($plan->risks());
    $this->patch(route('studio.progress'), ['task' => 12, 'kind' => 'day', 'marker' => 5, 'complete' => true])->assertSessionHasNoErrors();
    $this->patch(route('studio.updateSummary'), ['heading' => 'Risk C', 'note' => 'Review scanner rules.'])->assertSessionHasNoErrors();
    $names['PL'] = 'Delivery lead';
    $tasks[11]['PL'] = 'I';
    $risks[2]['PL'] = 'C';
    $risks[2]['QD'] = 'A/R';
    $url = route('studio.updateRoles');
    $payload = compact('names', 'tasks', 'risks');
    $this->patch($url, $payload)->assertSessionHasNoErrors()->assertRedirect(route('studio'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('roles.1.name', 'Delivery lead')->where('rows.11.raci.PL', 'I')
        ->where('risks.2.raci.QD', 'A/R')->where('risks.2.raci.PL', 'C')
        ->where('undoLabel', 'Edit roles and RACI'));
    $pdf = $this->get(route('studio.pdf'))->assertOk()->getContent();
    $page = pdfPageCommands($pdf);
    expect(str_replace("\0", '', $page))->toContain('Delivery lead');
    $this->patch($url, ['names' => $names + ['XYZ' => 'Unknown']] + $payload)->assertSessionHasErrors('raci');
    $this->patch($url, ['tasks' => array_slice($tasks, 1)] + $payload)->assertSessionHasErrors('tasks');
    $payload['risks'][2]['PL'] = 'X';
    $this->patch($url, $payload)->assertSessionHasErrors('risks.2.PL');
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('roles.1.name', 'Project lead')->where('rows.11.raci.PL', 'C')
        ->where('risks.2.raci.QD', 'R')->where('rows.11.completed_months', [5])
        ->where('risks.2.summary', 'Review scanner rules.'));
    $this->post(route('studio.redo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('roles.1.name', 'Delivery lead')->where('rows.11.raci.PL', 'I')
        ->where('risks.2.raci.QD', 'A/R')->where('rows.11.completed_months', [5]));
});

it('edits the project header and PDF without rescheduling work or changing the forecast', function (): void {
    $this->withoutVite();
    $this->patch(route('studio.progress'), ['task' => 12, 'kind' => 'day', 'marker' => 5, 'complete' => true])->assertSessionHasNoErrors();
    $this->patch(route('studio.updateSummary'), ['heading' => 'Risk C', 'note' => 'Review scanner rules.'])->assertSessionHasNoErrors();
    $url = route('studio.updateHeader');
    $header = [
        'project' => 'FASTrAC pilot review',
        'project_leader' => 'Pilot lead',
        'day' => 4,
        'objective' => 'Demonstrate the pilot.',
    ];
    $this->patch($url, $header)->assertSessionHasNoErrors()->assertRedirect(route('studio'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('header', $header)->where('project', $header['project'])
        ->where('days', 21)->where('rows.11.completed_months', [5])
        ->where('rows.11.start_month', 5)->where('rows.11.end_month', 10)
        ->where('summary.3.note', 'Review scanner rules.')->where('undoLabel', 'Edit project header'));
    $pdf = $this->get(route('studio.pdf'))->assertOk()
        ->assertHeader('Content-Disposition', 'inline; filename="fastrac-pilot-review-day-4-A4-color.pdf"')->getContent();
    $page = pdfPageCommands($pdf);
    expect(str_replace("\0", '', $page))->toContain($header['project'], $header['project_leader'], 'Day 4 of 21', $header['objective']);
    foreach (['day' => 22, 'objective' => str_repeat('a', 181), 'project' => '', 'project_leader' => ''] as $field => $value) {
        $this->patch($url, [$field => $value] + $header)->assertSessionHasErrors($field);
    }
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('header.day', 3)->where('header.project_leader', 'Lester Hurtado')->where('rows.11.completed_months', [5]));
    $this->post(route('studio.redo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('header', $header));
    $this->delete(route('studio.reset'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('header.day', 3)->where('edited', false));
});

it('moves day milestones in the Studio and PDF without changing schedules or recorded work', function (): void {
    $this->withoutVite();
    $url = route('studio.updateTimeline');
    $this->patch(route('studio.progress'), ['task' => 12, 'kind' => 'day', 'marker' => 10, 'complete' => true])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->has('milestones', 21)->where('milestones.9', 'PILOT')->where('milestones.10', ''));
    $labels = array_fill(0, 21, null);
    foreach ([3 => 'DATA/AI', 6 => 'FREEZE', 11 => 'TRIAL', 16 => 'RETURN', 20 => 'SCALE', 21 => 'PROOF'] as $day => $label) {
        $labels[$day - 1] = $label;
    }
    $this->patch($url, ['milestones' => $labels])->assertSessionHasNoErrors()->assertRedirect(route('studio'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('milestones.9', '')->where('milestones.10', 'TRIAL')->where('header.day', 3)
        ->where('rows.11.end_month', 10)->where('rows.11.completed_months', [10])
        ->where('elements', fn ($items): bool => collect($items)->pluck('text')->contains('TRIAL')));
    $pdf = $this->get(route('studio.pdf'))->assertOk()->getContent();
    $page = pdfPageCommands($pdf);
    expect(str_replace("\0", '', $page))->toContain('TRIAL', 'FREEZE')->not->toContain('PILOT');
    $this->patch($url, ['milestones' => array_slice($labels, 1)])->assertSessionHasErrors('milestones');
    $labels[10] = 'Way too long';
    $this->patch($url, ['milestones' => $labels])->assertSessionHasErrors('milestones.10');
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('milestones.9', 'PILOT')->where('rows.11.completed_months', [10]));
    $this->post(route('studio.redo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('milestones.10', 'TRIAL'));
    $this->delete(route('studio.reset'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('milestones.9', 'PILOT')->where('edited', false));
});

it('inserts and removes task rows without moving accomplishments to another task', function (): void {
    $this->withoutVite();
    $add = route('studio.addTask');
    $remove = route('studio.removeTask');
    $fields = [
        'task' => 13, 'title' => 'Verify synthetic ballots', 'start_month' => 3, 'end_month' => 6,
        'key_results' => ['G2'], 'tor_references' => ['Annex B-1'],
        'raci' => ['INV' => null, 'PL' => 'A', 'SE' => 'R', 'DO' => null, 'CE' => null, 'QD' => 'R'],
    ];
    $this->post($add, $fields)->assertSessionHasErrors('task');
    $this->delete($remove, ['task' => 23])->assertSessionHasErrors('task');
    $this->delete($remove, ['task' => 13])->assertSessionHasNoErrors()->assertRedirect(route('studio'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('tasks', 21)->where('capacity', 22)->where('rows.12.title', 'Build EMS election and ballot configuration')
        ->where('summary.1.automatic', fn ($text): bool => str_contains($text, 'of 21 tasks')));
    $this->post($add, $fields)->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('tasks', 22)->where('rows.12.title', $fields['title'])->where('rows.12.completed_months', [])
        ->where('rows.12.completed_key_results', [])->where('rows.12.raci.PL', 'A')->where('rows.12.key_results', ['G2'])
        ->where('rows.13.title', 'Build EMS election and ballot configuration'));
    $pdf = $this->get(route('studio.pdf'))->assertOk()->getContent();
    $page = pdfPageCommands($pdf);
    expect(str_replace("\0", '', $page))->toContain($fields['title'])->not->toContain('Load and validate synthetic election data');
    $this->post(route('studio.undo'));
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.12.completed_months', [2, 3])->where('rows.12.raci.SE', 'A/R')->where('edited', false));
    $this->post(route('studio.redo'));
    $this->post(route('studio.redo'));
    $this->delete($remove, ['task' => 1])->assertSessionHasNoErrors();
    $this->patch(route('studio.progress'), ['task' => 12, 'kind' => 'day', 'marker' => 3, 'complete' => true])->assertSessionHasNoErrors();
    $this->patch(route('studio.updateTask'), ['task' => 12, 'title' => 'Review ballots'] + $fields)->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.11.title', 'Review ballots')->where('rows.11.completed_months', [3]));
    $this->delete(route('studio.reset'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('tasks', 22)->where('rows.12.completed_months', [2, 3]));
});

it('keeps at least one task in the work plan', function (): void {
    $this->withoutVite();
    for ($i = 22; $i > 1; $i--) {
        $this->delete(route('studio.removeTask'), ['task' => $i])->assertSessionHasNoErrors();
    }
    $this->delete(route('studio.removeTask'), ['task' => 1])->assertSessionHasErrors('task');
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('tasks', 1));
});

it('reorders whole tasks and keeps subsequent timeline edits attached through undo and redo', function (): void {
    $this->withoutVite();
    $url = route('studio.reorderTask');
    $title = 'Load and validate synthetic election data';
    $this->patch($url, ['from' => 13, 'to' => 5])->assertSessionHasNoErrors()->assertRedirect(route('studio'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('tasks', 22)->where('rows.4.title', $title)
        ->where('rows.4.completed_months', [2, 3])->where('rows.4.raci.SE', 'A/R')
        ->where('rows.4.key_results', ['G2'])->where('rows.4.start_month', 2)->where('rows.4.end_month', 6)
        ->where('rows.12.title', 'Build and qualify one ACM pilot kit')
        ->where('undoLabel', 'Move Task 13 to 5'));
    $pdf = $this->get(route('studio.pdf'))->assertOk()->getContent();
    $stream = pdfPageCommands($pdf);
    $page = str_replace("\0", '', $stream);
    expect($page)->toContain($title, 'Build and qualify one ACM pilot kit');
    expect(strpos($page, $title))->toBeLessThan(strpos($page, 'Build and qualify one ACM pilot kit'));
    $this->post(route('studio.undo'));
    $this->patch($url, ['from' => 13, 'to' => 13])->assertSessionHasNoErrors();
    $this->patch($url, ['from' => 1, 'to' => 23])->assertSessionHasErrors('to');
    $this->patch($url, ['from' => 0, 'to' => 1])->assertSessionHasErrors('from');
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('edited', false)->where('rows.12.title', $title)->where('redoLabel', 'Move Task 13 to 5'));
    $this->post(route('studio.redo'));
    $this->patch(route('studio.progress'), ['task' => 5, 'kind' => 'day', 'marker' => 4, 'complete' => true])->assertSessionHasNoErrors();
    $this->patch($url, ['from' => 5, 'to' => 22])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.21.title', $title)->where('rows.21.completed_months', [2, 3, 4]));
    $this->delete(route('studio.reset'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.12.title', $title)->where('rows.12.completed_months', [2, 3]));
});

it('replaces a risk and its forecast without changing the identities of other risks', function (): void {
    $this->withoutVite();
    $add = route('studio.addRisk');
    $remove = route('studio.removeRisk');
    $risk = [
        'risk' => 3, 'title' => 'Pilot kit fails final acceptance', 'status' => 'pending',
        'target_or_threshold' => 'Run the checklist.', 'summary' => 'Hardware and QA test the kit.',
        'objective_impact' => ['G3' => 'direct', 'G5' => 'indirect'],
        'raci' => ['INV' => null, 'PL' => 'A', 'SE' => 'C', 'DO' => null, 'CE' => 'R', 'QD' => 'R'],
    ];
    $this->post($add, $risk)->assertSessionHasErrors('risk');
    $this->delete($remove, ['risk' => 3, 'id' => 'C'])->assertSessionHasNoErrors();
    $this->delete($remove, ['risk' => 3, 'id' => 'C'])->assertSessionHasErrors('risk');
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->has('risks', 5)->where('risks.2.id', 'D')->where('availableRisk.id', 'C')
        ->has('summary', 3)->where('summary.2.heading', 'Risk F'));
    $this->patch(route('studio.updateSummary'), ['heading' => 'Risk F', 'note' => 'Review the gap.'])->assertSessionHasNoErrors();
    $this->post($add, array_diff_key($risk, ['summary' => true]))->assertSessionHasErrors('summary');
    $this->post($add, $risk)->assertSessionHasNoErrors()->assertRedirect(route('studio'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->has('risks', 6)->where('availableRisk', null)->where('risks.2.title', $risk['title'])
        ->where('risks.2.raci.CE', 'R')->missing('risks.2.raci.INV')
        ->where('risks.2.objective_impact', $risk['objective_impact'])
        ->where('summary.3.note', $risk['summary'])->where('summary.3.status', 'in_progress')
        ->where('risks.5.summary', 'Review the gap.'));
    $pdf = $this->get(route('studio.pdf'))->assertOk()->getContent();
    $stream = pdfPageCommands($pdf);
    expect(str_replace("\0", '', $stream))->toContain($risk['title'], $risk['summary'], 'Review the gap.')->not->toContain('DRE and OMR applicability unresolved');
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->has('risks', 5)->has('summary', 3));
    $this->post(route('studio.undo'));
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('edited', false)
        ->where('risks.2.title', 'DRE and OMR applicability unresolved')->where('risks.2.raci.CE', 'C'));
    $this->post(route('studio.redo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('availableRisk.id', 'C'));
});

it('can clear the register and add a risk with no forecast entry', function (): void {
    $this->withoutVite();
    foreach (range('A', 'F') as $id) {
        $this->delete(route('studio.removeRisk'), ['risk' => 1, 'id' => $id])->assertSessionHasNoErrors();
    }
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->has('risks', 0)->has('summary', 2));
    $this->post(route('studio.addRisk'), [
        'risk' => 1, 'title' => 'Payment delay', 'status' => 'pending', 'target_or_threshold' => 'Review receipts.',
        'objective_impact' => ['G6' => 'direct'],
        'raci' => ['INV' => 'A', 'PL' => 'R', 'SE' => null, 'DO' => null, 'CE' => null, 'QD' => null],
    ])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->has('risks', 1)->where('risks.0.title', 'Payment delay')->where('risks.0.summary', null)->has('summary', 2));
    $this->delete(route('studio.reset'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->has('risks', 6)->has('summary', 4));
});

it('moves risk rows with their identities, impact, assignments and forecast links', function (): void {
    $this->withoutVite();
    $url = route('studio.reorderRisk');
    $move = ['from' => 3, 'to' => 1];
    $this->patch($url, $move)->assertSessionHasNoErrors()->assertRedirect(route('studio'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('risks.0.id', 'C')->where('risks.1.id', 'A')->where('risks.2.id', 'B')
        ->where('risks.0.status', 'immediate')->where('risks.0.raci.PL', 'A')->where('risks.0.raci.QD', 'R')
        ->where('risks.0.objective_impact.G3', 'direct')->where('risks.0.objective_impact.G2', 'indirect')
        ->where('summary.3.heading', 'Risk C')->where('undoLabel', 'Move Risk C to 1'));
    $pdf = $this->get(route('studio.pdf'))->assertOk()->getContent();
    $page = str_replace("\0", '', pdfPageCommands($pdf));
    $first = 'DRE and OMR applicability unresolved';
    $second = 'Startup funding received on Day 1';
    expect($page)->toContain($first, $second);
    expect(strpos($page, $first))->toBeLessThan(strpos($page, $second));
    $this->post(route('studio.undo'));
    $this->patch($url, ['from' => 2, 'to' => 2])->assertSessionHasNoErrors();
    $this->patch($url, ['from' => 1, 'to' => 7])->assertSessionHasErrors('to');
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('risks.2.id', 'C')->where('edited', false)->where('redoLabel', 'Move Risk C to 1'));
    $this->post(route('studio.redo'));
    $this->patch(route('studio.updateSummary'), ['heading' => 'Risk C', 'note' => 'Check scanner rules.'])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('risks.0.summary', 'Check scanner rules.'));
    $this->delete(route('studio.removeRisk'), ['risk' => 2, 'id' => 'A'])->assertSessionHasNoErrors();
    $this->patch($url, ['from' => 1, 'to' => 5])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('risks.4.id', 'C')->where('risks.4.summary', 'Check scanner rules.')->where('availableRisk.id', 'A'));
    $this->post(route('studio.addRisk'), [
        'risk' => 1, 'title' => 'Funding delay', 'status' => 'pending', 'target_or_threshold' => 'Review receipts.',
        'objective_impact' => ['G6' => 'direct'],
        'raci' => ['INV' => 'A', 'PL' => 'R', 'SE' => null, 'DO' => null, 'CE' => null, 'QD' => null],
    ])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('risks.1.id', 'A')->where('risks.1.title', 'Funding delay')->where('risks.5.id', 'C')
        ->where('risks.5.summary', 'Check scanner rules.'));
    $this->delete(route('studio.reset'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('risks.0.id', 'A')->where('risks.2.id', 'C'));
});

it('removes and replaces an objective without inheriting links or changing recorded work', function (): void {
    $this->withoutVite();
    $add = route('studio.addObjective');
    $remove = route('studio.removeObjective');
    $fields = [
        'id' => 'G3', 'short_label' => 'ACM readiness', 'target' => 'Qualify the pilot kit',
        'tasks' => [5, 6, 10, 12, 16, 17], 'impacts' => ['C' => 'direct', 'D' => 'direct', 'E' => 'indirect'],
    ];
    $this->post($add, $fields)->assertSessionHasErrors('id');
    $this->delete($remove, ['id' => 'G3'])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('availableObjective', 'G3')->where('groups.2.id', 'G4')->where('objectives', 5)
        ->where('rows.11.key_results', ['G5', 'G6'])->where('rows.5.completed_months', [1, 2, 3])
        ->missing('risks.2.objective_impact.G3')->where('risks.2.objective_impact.G4', 'indirect'));
    $this->post($add, ['tasks' => [23]] + $fields)->assertSessionHasErrors('id');
    $this->post($add, ['impacts' => ['X' => 'direct']] + $fields)->assertSessionHasErrors('id');
    $this->post($add, $fields)->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('groups.2.short_label', 'ACM readiness')->where('objectives', 6)
        ->where('rows.4.completed_key_results', fn ($ids): bool => collect($ids)->contains('G3'))
        ->where('rows.5.completed_key_results', [])->where('rows.5.completed_months', [1, 2, 3])
        ->where('rows.7.key_results', fn ($ids): bool => ! collect($ids)->contains('G3'))
        ->where('risks.4.objective_impact.G3', 'indirect')->missing('risks.0.objective_impact.G3'));
    $pdf = $this->get(route('studio.pdf'))->assertOk()->getContent();
    $stream = pdfPageCommands($pdf);
    expect(str_replace("\0", '', $stream))->toContain('ACM readiness', 'Qualify the pilot kit')->not->toContain('ACM DRE demo');
    $this->post(route('studio.undo'));
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('edited', false)->where('groups.2.short_label', 'ACM DRE demo')
        ->where('rows.11.key_results', ['G3', 'G5', 'G6'])->where('risks.0.objective_impact.G3', 'indirect'));
    $this->post(route('studio.redo'));
    $this->post(route('studio.redo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('groups.2.short_label', 'ACM readiness')->where('risks.4.objective_impact.G3', 'indirect'));
});

it('retains a final objective and edits the right column after earlier columns are removed', function (): void {
    $this->withoutVite();
    foreach (['G3', 'G2', 'G5', 'G1', 'G4'] as $id) {
        $this->delete(route('studio.removeObjective'), compact('id'))->assertSessionHasNoErrors();
    }
    $this->delete(route('studio.removeObjective'), ['id' => 'G6'])->assertSessionHasErrors('id');
    $this->patch(route('studio.updateObjective'), ['id' => 'G6', 'short_label' => 'Funding', 'target' => 'Capital'])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('objectives', 1)->where('groups.0.id', 'G6')->where('groups.0.target', 'Capital'));
    $this->delete(route('studio.reset'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('objectives', 6));
});

it('moves objective columns while retaining IDs, task completion and risk impacts', function (): void {
    $this->withoutVite();
    $url = route('studio.reorderObjective');
    $this->patch($url, ['from' => 3, 'to' => 1])->assertSessionHasNoErrors()->assertRedirect(route('studio'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('groups.0.id', 'G3')->where('groups.1.id', 'G1')->where('groups.2.id', 'G2')
        ->where('rows.4.completed_key_results', fn ($ids): bool => collect($ids)->contains('G3'))
        ->where('rows.11.key_results', ['G3', 'G5', 'G6'])->where('risks.2.objective_impact.G3', 'direct')
        ->where('risks.0.objective_impact.G3', 'indirect')->where('undoLabel', 'Move G3 to column 1'));
    $pdf = $this->get(route('studio.pdf'))->assertOk()->getContent();
    $page = str_replace("\0", '', pdfPageCommands($pdf));
    expect($page)->toContain('ACM DRE demo', 'Requirements, architecture and lab');
    expect(strpos($page, 'ACM DRE demo'))->toBeLessThan(strpos($page, 'Requirements, architecture and lab'));
    $this->post(route('studio.undo'));
    $this->patch($url, ['from' => 2, 'to' => 2])->assertSessionHasNoErrors();
    $this->patch($url, ['from' => 1, 'to' => 7])->assertSessionHasErrors('to');
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('groups.2.id', 'G3')->where('edited', false)->where('redoLabel', 'Move G3 to column 1'));
    $this->post(route('studio.redo'));
    $this->delete(route('studio.removeObjective'), ['id' => 'G1'])->assertSessionHasNoErrors();
    $this->patch($url, ['from' => 1, 'to' => 5])->assertSessionHasNoErrors();
    $this->patch(route('studio.updateObjective'), ['id' => 'G3', 'short_label' => 'Pilot demo', 'target' => 'Pilot kit'])->assertSessionHasNoErrors();
    $this->post(route('studio.addObjective'), ['id' => 'G1', 'short_label' => 'Readiness', 'target' => 'Checklist'])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page
        ->where('groups.1.id', 'G1')->where('groups.5.id', 'G3')->where('groups.5.short_label', 'Pilot demo')
        ->where('risks.2.objective_impact.G3', 'direct'));
    $this->delete(route('studio.reset'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('groups.2.short_label', 'ACM DRE demo'));
});

it('adds and removes a role with reversible task and risk assignments', function (): void {
    $this->withoutVite();
    $tasks = array_fill(0, 22, null);
    $tasks[0] = 'C';
    $risks = array_fill(0, 6, null);
    $risks[1] = 'R';
    $role = ['code' => 'QA', 'name' => 'Quality lead', 'tasks' => $tasks, 'risks' => $risks];
    $this->post(route('studio.addRole'), $role)->assertSessionHasNoErrors();
    $check = fn (Assert $page) => $page->has('roles', 7)->where('roles.6.name', 'Quality lead')->where('rows.0.raci.QA', 'C')->where('risks.1.raci.QA', 'R');
    $this->get(route('studio'))->assertInertia($check);
    $this->get(route('studio.pdf'))->assertOk();
    $this->delete(route('studio.removeRole'), ['code' => 'QA'])->assertSessionHasNoErrors();
    $removed = fn (Assert $page) => $page->has('roles', 6)->missing('rows.0.raci.QA')->missing('risks.1.raci.QA');
    $this->get(route('studio'))->assertInertia($removed);
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia($check);
    $this->post(route('studio.redo'));
    $this->get(route('studio'))->assertInertia($removed);
});

it('protects the role capacity and validates new RACI columns', function (): void {
    $role = ['name' => 'Quality lead', 'tasks' => array_fill(0, 22, null), 'risks' => array_fill(0, 6, null)];
    foreach (['PL' => false, 'QA' => true, 'UX' => true, 'HR' => false] as $code => $valid) {
        $response = $this->post(route('studio.addRole'), ['code' => $code] + $role);
        $valid ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('code');
    }
    foreach (['INV', 'PL', 'SE', 'DO', 'CE', 'QD', 'QA'] as $code) {
        $this->delete(route('studio.removeRole'), compact('code'))->assertSessionHasNoErrors();
    }
    $this->delete(route('studio.removeRole'), ['code' => 'UX'])->assertSessionHasErrors('code');
    $this->post(route('studio.addRole'), ['code' => 'QA', 'tasks' => ['X']] + $role)->assertSessionHasErrors('tasks.0');
});

it('reorders role columns without detaching task or risk assignments', function (): void {
    $this->withoutVite();
    $url = route('studio.reorderRole');
    $this->patch($url, ['from' => 3, 'to' => 7])->assertSessionHasErrors('to');
    $this->patch($url, ['from' => 3, 'to' => 1])->assertSessionHasNoErrors();
    $moved = fn (Assert $page) => $page->where('roles.0.code', 'SE')->where('roles.1.code', 'INV')
        ->where('rows.7.raci.SE', 'A/R')->where('risks.4.raci.SE', 'A')->where('undoLabel', 'Move SE to column 1');
    $this->get(route('studio'))->assertInertia($moved);
    $this->get(route('studio.pdf'))->assertOk();
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('roles.2.code', 'SE'));
    $this->post(route('studio.redo'));
    $this->get(route('studio'))->assertInertia($moved);
    $this->delete(route('studio.removeRole'), ['code' => 'SE'])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('roles.0.code', 'INV')->missing('rows.7.raci.SE')->missing('risks.4.raci.SE'));
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia($moved);
});

it('inserts and removes days with milestones, recorded work and reversible schedules', function (): void {
    $this->withoutVite();
    $url = route('studio.changePeriod');
    $this->patch(route('studio.progress'), ['task' => 12, 'kind' => 'day', 'marker' => 10, 'complete' => true])->assertSessionHasNoErrors();
    $this->patch($url, ['day' => 10, 'days' => 21, 'action' => 'before'])->assertSessionHasNoErrors();
    $inserted = fn (Assert $page) => $page->where('days', 22)->where('milestones.9', '')->where('milestones.10', 'PILOT')->where('milestones.21', 'PROOF')->where('rows.11.start_month', 5)->where('rows.11.end_month', 11)->where('rows.11.completed_months', [11]);
    $this->get(route('studio'))->assertInertia($inserted);
    $this->get(route('studio.pdf'))->assertOk();
    $this->patch($url, ['day' => 10, 'days' => 22, 'action' => 'remove'])->assertSessionHasNoErrors();
    $original = fn (Assert $page) => $page->where('days', 21)->where('milestones.9', 'PILOT')->where('rows.11.end_month', 10)->where('rows.11.completed_months', [10]);
    $this->get(route('studio'))->assertInertia($original);
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia($inserted);
    $this->post(route('studio.redo'));
    $this->get(route('studio'))->assertInertia($original);
});

it('protects milestones and recorded work and shifts the reporting day', function (): void {
    $this->withoutVite();
    $url = route('studio.changePeriod');
    foreach ([1, 2, 10, 22] as $day) {
        $this->patch($url, ['day' => $day, 'days' => 21, 'action' => 'remove'])->assertSessionHasErrors('day');
    }
    $this->patch($url, ['day' => 1, 'days' => 21, 'action' => 'after'])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('header.day', 4)->where('milestones.3', 'DATA/AI')->where('rows.11.start_month', 6));
    $this->patch($url, ['day' => 2, 'days' => 21, 'action' => 'remove'])->assertSessionHasErrors('day');
});

it('moves a timeline milestone and its completed work together while preventing split schedules', function (): void {
    $this->withoutVite();
    $url = route('studio.reorderPeriod');
    $this->patch(route('studio.progress'), ['task' => 12, 'kind' => 'day', 'marker' => 10, 'complete' => true])->assertSessionHasNoErrors();
    $this->patch($url, ['from' => 10, 'to' => 22])->assertSessionHasErrors('to');
    $this->patch($url, ['from' => 10, 'to' => 8])->assertSessionHasErrors('to');
    $original = fn (Assert $page) => $page->where('milestones.9', 'PILOT')->where('rows.11.completed_months', [10]);
    $this->get(route('studio'))->assertInertia($original);
    $this->patch($url, ['from' => 10, 'to' => 9])->assertSessionHasNoErrors();
    $moved = fn (Assert $page) => $page->where('days', 21)->where('milestones.8', 'PILOT')->where('milestones.9', '')->where('rows.11.completed_months', [9])->where('rows.11.end_month', 10)->where('undoLabel', 'Move Day 10 to Day 9');
    $this->get(route('studio'))->assertInertia($moved);
    $this->get(route('studio.pdf'))->assertOk();
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia($original);
    $this->post(route('studio.redo'));
    $this->get(route('studio'))->assertInertia($moved);
});

it('moves an inserted blank day past the reporting day and shifts task ranges', function (): void {
    $this->withoutVite();
    $this->patch(route('studio.changePeriod'), ['day' => 21, 'days' => 21, 'action' => 'after'])->assertSessionHasNoErrors();
    $this->patch(route('studio.reorderPeriod'), ['from' => 22, 'to' => 1])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('header.day', 4)->where('milestones.3', 'DATA/AI')->where('rows.0.start_month', 2)->where('rows.0.end_month', 2)->where('rows.0.completed_months', [2]));
});

it('removes and adds dashboard metrics with PDF output and reversible values', function (): void {
    $this->withoutVite();
    $url = route('studio.updateDashboard');
    $measures = $this->get(route('studio'))->inertiaProps('measures');
    $new = ['label' => 'Rehearsals', 'currency' => false, 'current' => 1, 'target' => 2, 'hidden' => false];
    $this->patch($url, ['measures' => [...$measures, $new]])->assertSessionHasErrors('measures');
    array_pop($measures);
    $this->patch($url, compact('measures'))->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->has('dashboard', 3));
    $measures[] = $new;
    $this->patch($url, compact('measures'))->assertSessionHasNoErrors();
    $check = fn (Assert $page) => $page->where('dashboard.3.label', 'Rehearsals')->where('dashboard.3.current', 1)->where('dashboard.3.target', 2);
    $this->get(route('studio'))->assertInertia($check);
    $pdf = $this->get(route('studio.pdf'))->assertOk()->getContent();
    $page = pdfPageCommands($pdf);
    expect(str_replace("\0", '', $page))->toContain('Rehearsals')->not->toContain('Demo packages');
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->has('dashboard', 3));
    $this->post(route('studio.redo'));
    $this->get(route('studio'))->assertInertia($check);
    $measures[3]['label'] = 'qualified KITS';
    $this->patch($url, compact('measures'))->assertSessionHasErrors('measures.3.label');
});

it('retains hidden funding amounts for forecasts and keeps one visible metric', function (): void {
    $this->withoutVite();
    $url = route('studio.updateDashboard');
    $measures = $this->get(route('studio'))->inertiaProps('measures');
    $measures[0]['hidden'] = $measures[1]['hidden'] = true;
    $measures[1]['current'] = 75000;
    $this->patch($url, compact('measures'))->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->has('dashboard', 2)->where('dashboard.0.label', 'Qualified kits')->where('summary.0.automatic', fn ($text) => str_contains($text, '$75,000')));
    $this->patch($url, ['measures' => array_slice($measures, 0, 2)])->assertSessionHasErrors('measures');
    $measures[1]['hidden'] = false;
    $this->patch($url, compact('measures'))->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('dashboard.0.current', 75000));
});

it('reorders visible dashboard metrics independently of funding and preserves order in the PDF', function (): void {
    $this->withoutVite();
    $url = route('studio.reorderMetric');
    $this->patch($url, ['from' => 2, 'to' => 5])->assertSessionHasErrors('to');
    $this->patch($url, ['from' => 2, 'to' => 4])->assertSessionHasNoErrors();
    $moved = fn (Assert $page) => $page->where('dashboard.3.label', 'Total received')->where('dashboard.3.target', 200000)->where('dashboard.3.current', 50000)->where('dashboard.1.label', 'Qualified kits')->where('undoLabel', 'Move Total received to position 4');
    $this->get(route('studio'))->assertInertia($moved);
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('dashboard.1.label', 'Total received'));
    $this->post(route('studio.redo'));
    $this->get(route('studio'))->assertInertia($moved);
    $measures = $this->get(route('studio'))->inertiaProps('measures');
    $measures[1]['current'] += 25000;
    $this->patch(route('studio.updateDashboard'), compact('measures'))->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('dashboard.3.current', 75000)->where('summary.0.automatic', fn ($text) => str_contains($text, '37.5%')));
    $pdf = $this->get(route('studio.pdf'))->assertOk()->getContent();
    $page = pdfPageCommands($pdf);
    expect(str_replace("\0", '', $page))->toMatch('/Qualified kits.*Demo packages.*Total received.*\$75,000.*\$200,000/s');
    $measures[0]['hidden'] = true;
    $this->patch(route('studio.updateDashboard'), compact('measures'))->assertSessionHasNoErrors();
    $this->patch($url, ['from' => 3, 'to' => 1])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->has('dashboard', 3)->where('dashboard.0.current', 75000)->where('measures.0.hidden', true));
});

it('replaces a linked forecast with an editable custom entry without deleting the risk', function (): void {
    $this->withoutVite();
    $url = route('studio.changeForecast');
    $entry = ['action' => 'add', 'heading' => 'Pilot', 'note' => 'Qualify one kit by Day 10.', 'status' => 'in_progress'];
    $this->patch($url, $entry)->assertSessionHasErrors('heading');
    $this->patch($url, ['action' => 'remove', 'heading' => 'Risk F'])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->has('summary', 3)->has('risks', 6)->where('hiddenForecasts.0', 'Risk F'));
    $this->patch($url, ['heading' => 'progress'] + $entry)->assertSessionHasErrors('heading');
    $this->patch($url, $entry)->assertSessionHasNoErrors();
    $check = fn (Assert $page) => $page->where('summary.3.heading', 'Pilot')->where('summary.3.status', 'in_progress')->where('summary.3.note', $entry['note']);
    $this->get(route('studio'))->assertInertia($check);
    $pdf = $this->get(route('studio.pdf'))->assertOk()->getContent();
    $page = pdfPageCommands($pdf);
    expect(str_replace("\0", '', $page))->toContain($entry['note'])->not->toContain('five-day schedule gap');
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->has('summary', 3));
    $this->post(route('studio.redo'));
    $this->get(route('studio'))->assertInertia($check);
    $this->patch(route('studio.updateSummary'), ['heading' => 'Pilot', 'note' => 'One kit qualified.', 'status' => 'complete'])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('summary.3.status', 'complete')->where('summary.3.note', 'One kit qualified.'));
    $this->patch($url, ['action' => 'remove', 'heading' => 'Pilot'])->assertSessionHasNoErrors();
    $this->patch($url, ['action' => 'restore', 'heading' => 'Risk F'])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('summary.2.heading', 'Risk F')->where('summary.2.note', fn ($text) => str_contains($text, 'five-day schedule gap')));
});

it('links new risk forecasts and protects the final summary row', function (): void {
    $this->withoutVite();
    $url = route('studio.changeForecast');
    foreach (['Progress', 'Startup', 'Risk C'] as $heading) {
        $this->patch($url, ['action' => 'remove', 'heading' => $heading])->assertSessionHasNoErrors();
    }
    $this->patch($url, ['action' => 'remove', 'heading' => 'Risk F'])->assertSessionHasErrors('heading');
    $this->patch($url, ['action' => 'link', 'heading' => 'Risk A', 'note' => 'Funds received.'])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('summary.1.heading', 'Risk A')->where('summary.1.status', 'complete')->where('risks.0.summary', 'Funds received.'));
    $this->patch($url, ['action' => 'restore', 'heading' => 'Progress'])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('summary.0.automatic', fn ($text) => str_contains($text, 'of 22 tasks')));
});

it('moves risk forecasts with their status and source while preserving automatic rows and PDF order', function (): void {
    $this->withoutVite();
    $url = route('studio.reorderForecast');
    $this->patch($url, ['from' => 3, 'to' => 5])->assertSessionHasErrors('to');
    $this->patch($url, ['from' => 3, 'to' => 1])->assertSessionHasNoErrors();
    $moved = fn (Assert $page) => $page->where('summary.0.heading', 'Risk F')->where('summary.0.status', 'on_hold')
        ->where('summary.1.heading', 'Startup')->where('summary.2.heading', 'Progress')
        ->where('summary.2.automatic', fn ($text) => str_contains($text, 'of 22 tasks'))->where('undoLabel', 'Move Risk F forecast to position 1');
    $this->get(route('studio'))->assertInertia($moved);
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('summary.2.heading', 'Risk F'));
    $this->post(route('studio.redo'));
    $this->get(route('studio'))->assertInertia($moved);
    $note = 'Review the schedule gap with Mike.';
    $this->patch(route('studio.updateSummary'), ['heading' => 'Risk F', 'note' => $note])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('summary.0.note', $note)->where('risks.5.summary', $note));
    $pdf = $this->get(route('studio.pdf'))->assertOk()->getContent();
    $page = pdfPageCommands($pdf);
    expect(str_replace("\0", '', $page))->toMatch('/Review the schedule gap with Mike.*Day 1 funding.*of 22 tasks.*Risk C/s');
});

it('reorders custom entries using only visible forecast positions', function (): void {
    $this->withoutVite();
    $change = route('studio.changeForecast');
    $this->patch($change, ['action' => 'remove', 'heading' => 'Startup'])->assertSessionHasNoErrors();
    $this->patch(route('studio.reorderForecast'), ['from' => 4, 'to' => 1])->assertSessionHasErrors('to');
    $this->patch($change, ['action' => 'add', 'heading' => 'Pilot', 'note' => 'Test one kit.', 'status' => 'in_progress'])->assertSessionHasNoErrors();
    $this->patch(route('studio.reorderForecast'), ['from' => 4, 'to' => 1])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('summary.0.heading', 'Pilot')->where('summary.0.note', 'Test one kit.')->where('summary.1.heading', 'Progress')->where('hiddenForecasts.0', 'Startup'));
});

it('derives completion after shortening or extending a schedule without recording work', function (): void {
    $this->withoutVite();
    $task = $this->get(route('studio'))->inertiaProps('rows.2');
    $fields = array_intersect_key($task, array_flip(['title', 'start_month', 'key_results', 'raci', 'tor_references'])) + ['task' => 3];
    $check = function (int $end, array $circles): void {
        $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('rows.2.end_month', $end)->where('rows.2.completed_months', [1, 2, 3])->where('rows.2.completed_key_results', $circles));
    };
    $this->patch(route('studio.updateTask'), $fields + ['end_month' => 3])->assertSessionHasNoErrors();
    $check(3, ['G1', 'G6']);
    $this->patch(route('studio.updateTask'), $fields + ['end_month' => 4])->assertSessionHasNoErrors();
    $check(4, []);
    $this->post(route('studio.undo'));
    $check(3, ['G1', 'G6']);
    $this->post(route('studio.undo'));
    $this->patch(route('studio.changePeriod'), ['action' => 'remove', 'day' => 4, 'days' => 21])->assertSessionHasNoErrors();
    $check(3, ['G1', 'G6']);
    $this->patch(route('studio.changePeriod'), ['action' => 'before', 'day' => 2, 'days' => 20])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('rows.2.completed_months', [1, 3, 4])->where('rows.2.completed_key_results', []));
});

it('keeps risk action, owners and review timing live until the written note is selected', function (bool $fallback): void {
    if ($fallback) {
        config(['app.oppm_font_directory' => storage_path('framework/testing/absent-fonts')]);
    }

    $this->withoutVite();
    $page = $this->get(route('studio'));
    $note = $page->inertiaProps('summary.3.note');
    expect($page->inertiaProps('summary.2.commentary'))->toContain('Due today (Day 3)', 'Software lead, QA and docs (R)', 'Project lead (A)');
    $risk = array_intersect_key($page->inertiaProps('risks.2'), array_flip(['title', 'status', 'objective_impact', 'raci', 'target_or_threshold', 'summary', 'manual_forecast'])) + ['risk' => 3, 'review_day' => 6];
    $risk['raci']['SE'] = 'R';
    $risk['raci']['QD'] = 'C';
    $risk['target_or_threshold'] = 'Check the test ballot criteria.';
    $this->patch(route('studio.updateRisk'), ['review_day' => 22] + $risk)->assertSessionHasErrors('review_day');
    $this->patch(route('studio.updateRisk'), $risk)->assertSessionHasNoErrors();
    $line = $this->get(route('studio'))->inertiaProps('summary.3.commentary');
    expect($line)->toContain('Urgent', 'By Day 6', 'Software lead (R)', 'Project lead (A)', $risk['target_or_threshold']);
    $pdf = function (): string {
        $bytes = $this->get(route('studio.pdf'))->assertOk()->getContent();

        return str_replace("\0", '', pdfPageCommands($bytes));
    };
    expect($pdf())->toContain('By Day 6', 'Software lead (R)')->not->toContain($note);
    $this->patch(route('studio.updateSummary'), ['heading' => 'Risk C', 'manual_forecast' => true, 'note' => $note])->assertSessionHasNoErrors();
    expect($pdf())->toContain($note)->not->toContain('By Day 6');
    $this->post(route('studio.undo'));
    $this->patch(route('studio.updateRisk'), ['status' => 'resolved'] + $risk)->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('summary.3.status', 'complete')->where('summary.3.note', $note)->where('summary.3.commentary', fn ($value) => str_starts_with($value, 'Resolved') && ! str_contains($value, 'Day 6')));
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('summary.3.commentary', $line));
})->with(['configured fonts' => false, 'core fonts' => true]);

it('moves linked risk deadlines with days and clears a removed deadline', function (): void {
    $this->withoutVite();
    $url = route('studio.changePeriod');
    $this->patch($url, ['days' => 21, 'action' => 'before', 'day' => 4])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('risks.2.review_day', 5)->where('risks.5.review_day', 3));
    $this->patch(route('studio.reorderPeriod'), ['from' => 5, 'to' => 4])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('risks.5.review_day', 3)->where('risks.2.review_day', 4));
    $this->patch($url, ['days' => 22, 'action' => 'remove', 'day' => 4])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('risks.2.review_day', null)->where('summary.3.commentary', fn ($value) => str_contains($value, 'Date unassigned')));
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('risks.2.review_day', 4));
});

it('reviews a written forecast against risk changes without rewriting it', function (): void {
    $this->withoutVite();
    $page = $this->get(route('studio'));
    $note = $page->inertiaProps('summary.3.note');
    expect($page->inertiaProps('summary.3.note_warnings'))->toBeEmpty()
        ->and($page->inertiaProps('summary.2.note_warnings'))->toBeEmpty();
    $risk = array_intersect_key($page->inertiaProps('risks.2'), array_flip(['title', 'status', 'objective_impact', 'raci', 'target_or_threshold', 'summary'])) + ['risk' => 3, 'review_day' => 6, 'manual_forecast' => true];
    $risk['raci']['SE'] = 'R';
    $risk['raci']['QD'] = 'C';
    $this->patch(route('studio.updateRisk'), $risk)->assertSessionHasNoErrors();
    $changed = fn (Assert $page) => $page->where('summary.3.note', $note)->where('summary.3.note_warnings', [
        'Deadline changed from Day 4 to Day 6.',
        'Responsible role changed from QA and docs to Software lead.',
    ]);
    $this->get(route('studio'))->assertInertia($changed);
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('summary.3.note_warnings', []));
    $this->post(route('studio.redo'));
    $this->get(route('studio'))->assertInertia($changed);
    $url = route('studio.updateSummary');
    $this->patch($url, ['heading' => 'Risk C', 'manual_forecast' => false, 'note' => $note])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('summary.3.manual_forecast', false)->where('summary.3.note', $note)->has('summary.3.note_warnings', 2));
    $this->patch($url, ['heading' => 'Risk C', 'note' => 'By Day 6, QA drafts the questions.'])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->has('summary.3.note_warnings', 1)->where('summary.3.note_warnings.0', fn ($text) => str_contains($text, 'Software lead')));
    $risk['summary'] = 'By Day 6, Software lead drafts the questions.';
    $this->patch($url, ['heading' => 'Risk C', 'note' => $risk['summary']])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('summary.3.note_warnings', []));
    $risk['raci']['PL'] = 'C';
    $risk['raci']['CE'] = 'A';
    $risk['status'] = 'resolved';
    $risk['target_or_threshold'] = 'Archive the response.';
    $this->patch(route('studio.updateRisk'), $risk)->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->has('summary.3.note_warnings', 3)->where('summary.3.note_warnings.0', 'Status changed from urgent to resolved.')->where('summary.3.note_warnings.1', 'Accountable role changed from Project lead to Hardware.'));
});

it('compares written funding figures with total receipts even with hidden funding bars', function (): void {
    $this->withoutVite();
    $note = '$50,000 received. 25% funded.';
    $url = route('studio.updateSummary');
    $this->patch($url, ['heading' => 'Startup', 'note' => $note])->assertSessionHasNoErrors();
    $page = $this->get(route('studio'));
    expect($page->inertiaProps('summary.0.note_warnings'))->toBeEmpty();
    $measures = $page->inertiaProps('measures');
    $measures[0]['hidden'] = $measures[1]['hidden'] = true;
    $measures[1]['current'] = 75000;
    $this->patch(route('studio.updateDashboard'), compact('measures'))->assertSessionHasNoErrors();
    $check = fn (Assert $page) => $page->where('summary.0.note', $note)->has('summary.0.note_warnings', 2)->where('summary.0.suggestion', '$75,000 received. 37.5% funded.');
    $this->get(route('studio'))->assertInertia($check);
    $this->patch($url, ['heading' => 'Startup', 'note' => '$75,000 received. 37.5% funded.'])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('summary.0.note_warnings', [])->where('summary.0.suggestion', null));
    $this->post(route('studio.undo'));
    $this->get(route('studio'))->assertInertia($check);
    $this->patch($url, ['heading' => 'Startup', 'note' => 'Startup cash $50,000. $150,000 remaining'])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->has('summary.0.note_warnings', 1)->where('summary.0.suggestion', 'Startup cash $50,000. $125,000 remaining'));
});

it('reviews counts and milestone claims without rewriting forecasts or assuming a target is an actual', function (): void {
    $this->withoutVite();
    $milestones = $this->get(route('studio'))->inertiaProps('milestones');
    $milestones[9] = '';
    $milestones[10] = 'PILOT';
    $this->patch(route('studio.updateTimeline'), compact('milestones'))->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->has('summary.1.note_warnings', 1)->where('summary.1.suggestion', null));
    $note = '3 of 22 tasks complete. PILOT by Day 10. Target 8 tasks complete by Day 12.';
    $this->patch(route('studio.updateSummary'), ['heading' => 'Progress', 'note' => $note])->assertSessionHasNoErrors();
    $this->patch(route('studio.progress'), ['task' => 12, 'kind' => 'day', 'marker' => 5, 'scope' => 'entire', 'complete' => true])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('summary.1.note', $note)->has('summary.1.note_warnings', 2)->where('summary.1.suggestion', '4 of 22 tasks complete. PILOT by Day 11. Target 8 tasks complete by Day 12.'));
    $this->patch(route('studio.updateSummary'), ['heading' => 'Progress', 'note' => 'Project ends on Day 21.'])->assertSessionHasNoErrors();
    $this->patch(route('studio.changePeriod'), ['days' => 21, 'action' => 'after', 'day' => 21])->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('summary.1.suggestion', 'Project ends on Day 22.'));
});

it('recovers browser drafts after reset and rejects damaged or outdated copies without losing edits', function (): void {
    $this->withoutVite();
    $base = $this->get(route('studio'));
    expect($base->inertiaProps('snapshot'))->toBeNull();
    $this->patch(route('studio.progress'), ['task' => 12, 'kind' => 'day', 'marker' => 5, 'complete' => true])->assertSessionHasNoErrors();
    $edited = $this->get(route('studio'));
    $snapshot = $edited->inertiaProps('snapshot');
    expect($edited->inertiaProps('currentStats.squares'))->toBe($base->inertiaProps('baselineStats.squares') + 1);
    $this->delete(route('studio.reset'));
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('edited', false));
    $this->post(route('studio.restoreDraft'), compact('snapshot'))->assertSessionHasNoErrors()->assertRedirect(route('studio'));
    foreach (['invalid', Crypt::encryptString('{"version":"obsolete","changes":[]}')] as $bad) {
        $this->post(route('studio.restoreDraft'), ['snapshot' => $bad])->assertSessionHasErrors('snapshot');
    }
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('rows.11.completed_months', [5])->where('undoLabel', null)->where('redoLabel', null)->where('revision', $edited->inertiaProps('revision')));
    $this->get(route('studio.pdf'))->assertOk();
});

it('round trips Task 7 editor state, rendered content and funding through YAML', function (): void {
    $this->withoutVite();
    $page = $this->get(route('studio'));
    $measures = $page->inertiaProps('measures');
    $measures[0]['hidden'] = true;
    $measures[1]['current'] = 75000;
    $header = $page->inertiaProps('header');
    $header['project'] = 'FASTrAC: Pilot #2';
    $milestones = $page->inertiaProps('milestones');
    $milestones[9] = 'TRIAL';
    $risk = array_intersect_key($page->inertiaProps('risks.2'), array_flip(['title', 'status', 'objective_impact', 'raci', 'target_or_threshold', 'summary'])) + ['risk' => 3, 'review_day' => 6, 'manual_forecast' => true];
    $risk['raci']['SE'] = 'R';
    $risk['raci']['QD'] = 'C';
    foreach ([
        'updateHeader' => $header,
        'updateTimeline' => compact('milestones'),
        'updateRisk' => $risk,
        'updateSummary' => ['heading' => 'Startup', 'note' => '$50,000 received. 25% funded.'],
        'updateDashboard' => compact('measures'),
        'progress' => ['task' => 12, 'kind' => 'day', 'marker' => 5, 'scope' => 'entire', 'complete' => true],
        'reorderTask' => ['from' => 13, 'to' => 5],
    ] as $route => $fields) {
        $this->patch(route('studio.'.$route), $fields)->assertSessionHasNoErrors();
    }
    $before = $this->get(route('studio'));
    $pdfPage = function (): string {
        $pdf = $this->get(route('studio.pdf'))->assertOk()->getContent();

        return pdfPageCommands($pdf);
    };
    $content = $pdfPage();
    $yaml = $this->get(route('studio.exportYaml'))->assertDownload('studio-plan.yaml')->getContent();
    $file = tempnam(sys_get_temp_dir(), 'oppm');
    try {
        file_put_contents($file, $yaml);
        $plan = app(OppmYamlLoader::class)->load($file);
        expect($plan->project())->toBe($header['project']);
    } finally {
        unlink($file);
    }
    $this->delete(route('studio.reset'));
    $this->post(route('studio.importYaml'), compact('yaml'))->assertSessionHasNoErrors()->assertRedirect(route('studio'));
    $after = $this->get(route('studio'));
    foreach (['revision', 'elements', 'rows', 'risks', 'roles', 'groups', 'measures', 'summary', 'header', 'milestones', 'currentStats'] as $key) {
        expect($after->inertiaProps($key))->toBe($before->inertiaProps($key));
    }
    expect($pdfPage())->toBe($content);
    expect($this->get(route('studio.exportYaml'))->getContent())->toBe($yaml);
    expect($after->inertiaProps('undoLabel'))->toBeNull();
    foreach (['oppm: [', 'oppm: {}', str_replace('Pilot #2', 'Pilot #3', $yaml), 'oppm: &x [*x]'] as $bad) {
        $this->post(route('studio.importYaml'), ['yaml' => $bad])->assertSessionHasErrors('yaml');
        expect($this->get(route('studio'))->inertiaProps('revision'))->toBe($before->inertiaProps('revision'));
    }
    $this->post(route('studio.importYaml'), ['yaml' => file_get_contents(resource_path('oppm/fastrac_task_7_partial_progress.yaml'))])->assertSessionHasNoErrors();
    expect($this->get(route('studio'))->inertiaProps('edited'))->toBeFalse();
});

it('imports an unsigned independent plan and retains edits through export and recovery', function (): void {
    $this->withoutVite();
    $yaml = $this->get(route('studio'))->inertiaProps('starterYaml');
    expect($yaml)->toBe(file_get_contents(resource_path('oppm/studio_example.yaml')));
    $url = route('studio.importYaml');
    $this->post($url, compact('yaml'))->assertSessionHasNoErrors();
    $page = $this->get(route('studio'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('independent', true)->where('starterYaml', $yaml)->where('project', 'Community Library Launch')
        ->where('summary.0.note', 'Finish cataloguing before the Day 8 review.')
        ->where('summary.0.automatic', '2 of 7 tasks complete, 2 in progress, 3 pending.')
        ->where('tasks', 7)->where('days', 12)
        ->where('rows.0.completed_key_results', ['G3'])->where('rows.2.completed_key_results', [])
        ->has('roles', 3)->has('groups', 3)->has('risks', 2)->has('dashboard', 3)->has('summary', 2));
    $measures = $page->inertiaProps('measures');
    $measures[0]['current'] = 200;
    $this->patch(route('studio.updateDashboard'), compact('measures'))->assertSessionHasNoErrors();
    $this->patch(route('studio.progress'), ['task' => 3, 'kind' => 'day', 'marker' => 5, 'scope' => 'entire', 'complete' => true])->assertSessionHasNoErrors();
    $edited = $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('dashboard.0.current', 200)->where('rows.2.completed_key_results', ['G1'])->has('summary', 2));
    $this->get(route('studio.pdf'))->assertOk();
    $export = $this->get(route('studio.exportYaml'))->assertDownload('studio-plan.yaml')->getContent();
    $this->delete(route('studio.reset'));
    $this->post($url, ['yaml' => $export])->assertSessionHasNoErrors();
    expect($this->get(route('studio'))->inertiaProps('elements'))->toBe($edited->inertiaProps('elements'));
    foreach (['[G3]' => '[G9]', 'LIB: R' => 'XYZ: R', '[3, 4]' => '[3, 9]', 'end: 12' => 'end: 13', 'periods: 12' => 'periods: 37', 'current: 156' => 'current: -1', 'project_leader:' => 'unknown:'] as $from => $to) {
        $this->post($url, ['yaml' => str_replace($from, $to, $yaml)])->assertSessionHasErrors('yaml');
    }
    expect($this->get(route('studio'))->inertiaProps('revision'))->toBe($edited->inertiaProps('revision'));
});

it('renders a one-day unsigned plan without risks or funding and edits its sole metric', function (): void {
    $this->withoutVite();
    $yaml = <<<'YAML'
oppm:
  header: {project: Workshop, project_leader: Kim, date: Day 1 of 1, wig: {text: Teach a class}}
  timeline: {unit: day, relative: true, periods: 1}
  stakeholders: [{code: K, name: Kim}]
  key_results: [{id: CLASS, short_label: Attendance, target: Ten people}]
  initiatives: [{title: Teach, start: 1, end: 1, raci: {K: A/R}, key_results: [CLASS]}]
  dashboard: [{label: Attendees, current: 5, target: 10}]
YAML;
    $this->post(route('studio.importYaml'), compact('yaml'))->assertSessionHasNoErrors();
    $page = $this->get(route('studio'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('risks', 0)->has('summary', 1)->where('days', 1)->where('tasks', 1));
    $measures = $page->inertiaProps('measures');
    $measures[0]['current'] = 10;
    $this->patch(route('studio.updateDashboard'), compact('measures'))->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('dashboard.0.current', 10)->missing('comparison.Funding')->where('comparison.Dashboard.0.baseline', 5)->where('comparison.Dashboard.0.delta', 5));
    $this->get(route('studio.pdf'))->assertOk();
});

it('previews without writes and approves a reversible AI progress batch against the same revision', function (): void {
    $this->withoutVite();
    $preview = route('studio.previewUpdate');
    $apply = route('studio.applyUpdate');
    $base = $this->get(route('studio'));
    $proposal = ['revision' => substr($base->inertiaProps('revision'), 0, 16), 'changes' => [
        ['ref' => 'metric-2', 'value' => 75000],
        ['ref' => 'task-12', 'value' => range(5, 10)],
        ['ref' => 'risk-3', 'value' => 'resolved'],
    ]];
    $response = $this->postJson($preview, compact('proposal'))->assertOk()->assertJsonCount(3, 'rows')->assertJsonPath('rows.2.before', 'Immediate');
    expect($response->json('rows.0.after'))->toContain('37.5% funded')->and($response->json('rows.1.warning'))->toContain('Day 3');
    $approved = ['metric-2', 'task-12', 'risk-3'];
    $proof = $response->json('proof');
    $payload = compact('proposal', 'proof', 'approved');
    $this->post($apply, ['approved' => []] + $payload)->assertSessionHasErrors('approved');
    $this->post($apply, ['proof' => str_repeat('0', 64)] + $payload)->assertSessionHasErrors('proposal');
    $tampered = $payload;
    $tampered['proposal']['changes'][0]['value'] = 99999;
    $this->post($apply, $tampered)->assertSessionHasErrors('proposal');
    foreach ([['task-12', [4]], ['risk-7', 'resolved'], ['metric-1', 30000], ['metric-2', -1], ['task-12', [5, 5]], ['risk-3', 'bogus']] as [$ref,$value]) {
        $bad = $proposal;
        $bad['changes'] = [compact('ref', 'value')];
        $this->postJson($preview, ['proposal' => $bad])->assertUnprocessable();
    }
    expect($this->get(route('studio'))->inertiaProps('revision'))->toBe($base->inertiaProps('revision'));
    $this->post($apply, $payload)->assertSessionHasNoErrors();
    $edited = $this->get(route('studio'))->assertInertia(fn (Assert $p) => $p->where('dashboard.1.current', 75000)->where('dashboard.0.current', 50000)->where('risks.2.status', 'resolved')->where('currentStats.complete', 4)->where('rows.11.completed_key_results', ['G3', 'G5', 'G6'])->where('undoLabel', 'AI Update'));
    $rows = collect($edited->inertiaProps('comparison'))->collapse()->keyBy('label');
    expect($rows['Tasks complete']['delta'])->toBe(4.5);
    foreach ([
        'Completed tasks' => [3, 4, 1],
        'Filled timeline squares' => [29, 35, 6],
        'Total received' => [50000, 75000, 25000],
        'Budget funded' => [25, 37.5, 12.5],
        'Remaining funding' => [150000, 125000, -25000],
        'Immediate attention' => [2, 1, -1],
    ] as $label => $expected) {
        expect([$rows[$label]['baseline'], $rows[$label]['current'], $rows[$label]['delta']])->toEqual($expected);
    }
    $this->post($apply, $payload)->assertSessionHasErrors('proposal');
    $this->post(route('studio.undo'));
    expect($this->get(route('studio'))->inertiaProps('revision'))->toBe($base->inertiaProps('revision'));
    $this->post(route('studio.redo'));
    expect($this->get(route('studio'))->inertiaProps('revision'))->toBe($edited->inertiaProps('revision'));
    $this->post(route('studio.undo'));
    $this->post($apply, ['approved' => ['metric-2', 'risk-3']] + $payload)->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $p) => $p->where('currentStats.complete', 3)->where('dashboard.1.current', 75000)->where('risks.2.status', 'resolved')->where('comparison.Progress.1.delta', 0)->where('comparison.Risks.0.delta', -1));
});

it('previews and downloads the current session as a single landscape PDF', function (string $size, string $appearance): void {
    $this->withoutVite();
    $this->patch(route('studio.progress'), ['task' => 12, 'kind' => 'day', 'marker' => 5, 'scope' => 'entire', 'complete' => true])->assertSessionHasNoErrors();
    $studio = $this->get(route('studio'));
    $query = compact('size', 'appearance') + ['revision' => $studio->inertiaProps('revision')];
    $name = "fastrac-task-7-simulation-day-3-$size-$appearance.pdf";
    $streams = [];
    foreach ([0 => 'inline', 1 => 'attachment'] as $download => $disposition) {
        $pdf = $this->get(route('studio.pdf', $query + compact('download')))->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', $disposition.'; filename="'.$name.'"')->getContent();
        expect(preg_match_all('~/Type\s*/Page\b~', $pdf))->toBe(1)
            ->and($pdf)->toContain('/MediaBox [0.000000 0.000000 '.($size === 'A3' ? '1190.55' : '841.8'));
        $page = pdfPageCommands($pdf);
        expect(str_replace("\0", '', $page))->toContain('4 of 22 tasks complete', 'Lester Hurtado', 'Immediate attention')
            ->and((bool) preg_match('/^([\d.]+) (?!\1 \1 (?:rg|RG))[\d.]+ [\d.]+ (?:rg|RG)$/m', $page))->toBe($appearance === 'color');
        $streams[] = $page;
    }
    expect($streams[0])->toBe($streams[1]);
})->with(['A4', 'A3'])->with(['color', 'monochrome']);

it('uses safe project names and rejects invalid PDF options and stale revisions', function (): void {
    $this->withoutVite();
    $revision = $this->get(route('studio'))->inertiaProps('revision');
    $this->post(route('studio.importYaml'), ['yaml' => file_get_contents(resource_path('oppm/studio_example.yaml'))])->assertSessionHasNoErrors();
    $this->get(route('studio.pdf', compact('revision')))->assertStatus(409);
    $this->get(route('studio.pdf', ['download' => 1]))->assertDownload('community-library-launch-day-4-A4-color.pdf');
    $this->get(route('studio.pdf', ['download' => 1, 'filename' => 'Board copy']))->assertDownload('Board copy.pdf');
    foreach (['size' => 'A2', 'appearance' => 'blue', 'download' => 'unknown', 'filename' => '../bad'] as $field => $value) {
        $this->get(route('studio.pdf', [$field => $value]))->assertSessionHasErrors($field);
    }
});

it('creates an independent Day 1 plan and protects it from invalid replacements', function (): void {
    $this->withoutVite();
    $input = ['project' => 'Tree Day', 'leader' => 'Mara Cruz', 'objective' => 'Plant 60 trees', 'days' => 10, 'metric' => 'Trees planted', 'target' => 60, 'tasks' => [['title' => 'Prepare soil', 'start' => 1, 'end' => 3]]];
    $this->post(route('studio.createPlan'), $input)->assertSessionHasNoErrors()->assertRedirect(route('studio'));
    $input['tasks'][0]['end'] = 11;
    $this->post(route('studio.createPlan'), $input)->assertSessionHasErrors('tasks.0.end');
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('project', 'Tree Day')->where('independent', true)->where('days', 10)->where('tasks', 1)->where('rows.0.start_month', 1)->where('rows.0.end_month', 3)->where('rows.0.raci.PL', 'A/R')->where('rows.0.completed_months', [])->where('undoLabel', null)->has('risks', 0));
});

it('offers a blank sheet and single page printout without example content', function (string $size): void {
    $elements = $this->withoutVite()->get(route('studio'))->assertOk()->inertiaProps('blankElements');
    expect(collect($elements)->pluck('text')->implode(' '))->toContain('Major Tasks')->not->toContain('Lester', 'KwYC', 'FASTrAC');
    $pdf = $this->get(route('studio.blankPdf', ['size' => $size, 'download' => 1]))->assertOk()->assertDownload("oppm-blank-$size.pdf")->getContent();
    expect(preg_match_all('~/Type\s*/Page\b~', $pdf))->toBe(1);
})->with(['A4', 'A3']);

it('maps daily lead commitments into the preview and execution scoreboard', function (): void {
    $this->withoutVite();
    $input = ['project' => 'Shirt shop', 'leader' => 'Ana', 'objective' => 'Sell 100 shirts', 'days' => 30, 'metric' => 'Shirts sold', 'baseline' => 20, 'target' => 100, 'tasks' => [['title' => 'List shirts', 'start' => 1, 'end' => 3]], 'leads' => [['label' => 'Follow-ups', 'daily' => 5], ['label' => 'Posts', 'daily' => 1]]];
    foreach ([0, -1, 1.5, 999999999] as $daily) {
        $this->postJson(route('studio.previewPlan'), ['leads' => [['label' => 'Posts', 'daily' => $daily]]] + $input)->assertJsonValidationErrors('leads.0.daily');
    }
    $this->postJson(route('studio.previewPlan'), ['leads' => array_fill(0, 4, $input['leads'][0])] + $input)->assertJsonValidationErrors('leads');
    $preview = $this->postJson(route('studio.previewPlan'), $input)->assertOk()->json();
    $this->post(route('studio.createPlan'), $input)->assertRedirect(route('studio'));
    $page = $this->get(route('studio'));
    expect($page->inertiaProps('elements'))->toEqual($preview)
        ->and(array_column($page->inertiaProps('dashboard'), 'target'))->toBe([100, 150, 30])
        ->and(array_column($page->inertiaProps('dashboard'), 'current'))->toBe([20, 0, 0])
        ->and($page->inertiaProps('execution.outcome'))->toBe('Shirts sold')
        ->and($page->inertiaProps('execution.leads'))->toBe(['Follow-ups', 'Posts']);
});

it('keeps the guided starting count in the preview and on day one', function (): void {
    $this->withoutVite();
    $input = ['project' => 'Garden', 'leader' => 'Mara', 'objective' => 'Grow from 12 to 60 trees', 'days' => 10, 'metric' => 'Trees planted', 'baseline' => 12, 'target' => 60, 'tasks' => [['title' => 'Plant seedlings', 'start' => 1, 'end' => 10]]];
    foreach ([-1, 1.5, 1000000000] as $invalid) {
        $this->postJson(route('studio.previewPlan'), ['baseline' => $invalid] + $input)->assertJsonValidationErrors('baseline');
    }
    $preview = $this->postJson(route('studio.previewPlan'), $input)->assertOk()->json();
    $this->post(route('studio.createPlan'), $input)->assertRedirect(route('studio'));
    $page = $this->get(route('studio'));
    expect($page->inertiaProps('dashboard.0.current'))->toBe(12)->and($page->inertiaProps('elements'))->toEqual($preview)->and($page->inertiaProps('currentStats.complete'))->toBe(0);
});

it('previews the same sheet as creation without replacing the session', function (): void {
    $this->withoutVite();
    $before = $this->get(route('studio'))->inertiaProps('revision');
    $input = ['project' => 'Tree Day', 'leader' => 'Mara Cruz', 'objective' => 'Plant trees', 'days' => 10, 'metric' => 'Trees planted', 'target' => 60, 'tasks' => [['title' => 'Prepare soil', 'start' => 1, 'end' => 3]]];
    $preview = $this->postJson(route('studio.previewPlan'), $input)->assertOk()->json();
    expect(collect($preview)->pluck('text'))->toContain('Tree Day', 'Prepare soil');
    $entry = $this->postJson(route('studio.previewPlan', ['entry' => 1]), $input)->assertOk()->json();
    expect(collect($entry)->pluck('text')->all())->toEqual(collect($preview)->pluck('text')->all());
    $taskY = fn (array $elements) => collect($elements)->firstWhere('text', 'Prepare soil')['attrs']['y'];
    expect($taskY($entry))->toEqual($taskY($preview) - 9);
    expect($this->get(route('studio'))->inertiaProps('revision'))->toBe($before);
    $this->post(route('studio.createPlan'), $input)->assertRedirect(route('studio'));
    expect($this->get(route('studio'))->inertiaProps('elements'))->toEqual($preview);
    $this->postJson(route('studio.previewPlan'), array_replace($input, ['days' => 2]))->assertUnprocessable()->assertJsonValidationErrors('tasks.0.end');
});

it('keeps setup columns independent of the dashboard and assigns only the first objective and role', function (): void {
    $this->withoutVite();
    $input = ['project' => 'Tree Day', 'leader' => 'Mara Cruz', 'objective' => 'Plant trees', 'days' => 10, 'metric' => 'Trees planted', 'target' => 60, 'tasks' => [['title' => 'Prepare soil', 'start' => 1, 'end' => 3]],
        'objectives' => [['label' => 'Site readiness', 'target' => '3 sites'], ['label' => 'Survival', 'target' => '95%']],
        'roles' => [['code' => 'LD', 'name' => 'Site lead'], ['code' => 'QA', 'name' => 'Inspector']]];
    $elements = $this->postJson(route('studio.previewPlan'), $input)->assertOk()->json();
    expect(collect($elements)->pluck('text'))->toContain('Site lead', 'Inspector', 'Trees planted');
    $this->post(route('studio.createPlan'), $input)->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('groups.0.short_label', 'Site readiness')->where('groups.1.target', '95%')->where('roles.1.name', 'Inspector')->where('rows.0.raci.LD', 'A/R')->where('rows.0.key_results', ['G1']));
    $input['roles'][1]['code'] = 'LD';
    $input['objectives'][1]['label'] = '';
    $this->postJson(route('studio.previewPlan'), $input)->assertJsonValidationErrors(['roles.1.code', 'objectives.1.label']);
});

it('preserves setup objective and RACI selections without marking any work complete', function (): void {
    $input = ['project' => 'Tree Day', 'leader' => 'Mara Cruz', 'objective' => 'Plant trees', 'days' => 10, 'metric' => 'Trees planted', 'target' => 60,
        'objectives' => [['label' => 'Site readiness', 'target' => '3 sites'], ['label' => 'Survival', 'target' => '95%']],
        'roles' => [['code' => 'LD', 'name' => 'Site lead'], ['code' => 'QA', 'name' => 'Inspector']],
        'tasks' => [['title' => 'Prepare soil', 'start' => 1, 'end' => 3, 'key_results' => ['G1', 'G2'], 'raci' => ['LD' => 'A', 'QA' => 'R']], ['title' => 'Inspect trees', 'start' => 5, 'end' => 6, 'key_results' => ['G2'], 'raci' => ['QA' => 'A/R']]]];
    $this->withoutVite();
    $elements = $this->postJson(route('studio.previewPlan'), $input)->assertOk()->json();
    foreach ([['key_results' => []], ['key_results' => ['G3']], ['key_results' => ['G1', 'G1']], ['raci' => []], ['raci' => ['XX' => 'R']], ['raci' => ['LD' => 'X']]] as $invalid) {
        $this->postJson(route('studio.previewPlan'), array_replace($input, ['tasks' => [array_replace($input['tasks'][0], $invalid)]]))->assertUnprocessable();
    }
    $this->post(route('studio.createPlan'), $input)->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('rows.0.key_results', ['G1', 'G2'])->where('rows.0.raci.LD', 'A')->where('rows.0.raci.QA', 'R')->where('rows.1.key_results', ['G2'])->where('rows.1.raci.QA', 'A/R')->where('rows.0.completed_months', [])->where('rows.0.completed_key_results', []));
    expect($this->get(route('studio'))->inertiaProps('elements'))->toEqual($elements);
});

it('previews and creates risk impacts and owners independently of task assignments', function (): void {
    $risk = ['id' => 'A', 'title' => 'Late delivery', 'status' => 'immediate', 'target_or_threshold' => 'Confirm by Day 3', 'review_day' => 3, 'objective_impact' => ['G1' => 'direct', 'G2' => 'indirect'], 'raci' => ['LD' => 'A', 'QA' => 'R']];
    $input = ['project' => 'Tree Day', 'leader' => 'Mara Cruz', 'objective' => 'Plant trees', 'days' => 10, 'metric' => 'Trees planted', 'target' => 60,
        'objectives' => [['label' => 'Site readiness', 'target' => '3 sites'], ['label' => 'Survival', 'target' => '95%']],
        'roles' => [['code' => 'LD', 'name' => 'Site lead'], ['code' => 'QA', 'name' => 'Inspector']],
        'tasks' => [['title' => 'Prepare soil', 'start' => 1, 'end' => 3]], 'risks' => [$risk]];
    $this->withoutVite();
    $elements = $this->postJson(route('studio.previewPlan'), $input)->assertOk()->json();
    expect(collect($elements)->pluck('text'))->toContain('Late delivery', 'Confirm by Day 3', 'Direct', 'Indirect');
    foreach ([['review_day' => 11], ['objective_impact' => ['G3' => 'direct']], ['objective_impact' => ['G1' => 'other']], ['raci' => []], ['raci' => ['XX' => 'R']], ['status' => 'other']] as $invalid) {
        $this->postJson(route('studio.previewPlan'), array_replace($input, ['risks' => [array_replace($risk, $invalid)]]))->assertUnprocessable();
    }
    $this->post(route('studio.createPlan'), $input)->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('risks.0.objective_impact.G1', 'direct')->where('risks.0.objective_impact.G2', 'indirect')->where('risks.0.raci.LD', 'A')->where('risks.0.raci.QA', 'R')->where('risks.0.review_day', 3)->where('rows.0.raci.LD', 'A/R')->where('rows.0.completed_months', []));
});

it('keeps setup forecasts live, prioritizes risks, and preserves written rows at creation', function (): void {
    $this->withoutVite();
    $risk = ['id' => 'A', 'title' => 'Weather', 'status' => 'pending', 'target_or_threshold' => 'Check forecast', 'review_day' => 3, 'objective_impact' => ['G1' => 'direct'], 'raci' => ['PL' => 'A', 'QA' => 'R']];
    $input = ['project' => 'Tree Day', 'leader' => 'Mara Cruz', 'objective' => 'Plant trees', 'days' => 10, 'metric' => 'Trees planted', 'target' => 60,
        'roles' => [['code' => 'PL', 'name' => 'Site lead'], ['code' => 'QA', 'name' => 'Inspector']],
        'tasks' => [['title' => 'Prepare soil', 'start' => 1, 'end' => 3]], 'risks' => [$risk, ['id' => 'B', 'status' => 'resolved'] + $risk, ['id' => 'C', 'status' => 'immediate'] + $risk],
        'forecast' => ['summary' => ['Progress' => 'Permits received.', 'Next' => 'Check the trail.'], 'manual' => []]];
    $url = route('studio.previewPlan');
    $before = $this->get(route('studio'))->inertiaProps('revision');
    $preview = $this->postJson($url, $input)->assertOk()->assertJsonCount(4, 'rows')->assertJsonPath('rows.1.heading', 'Risk C')->assertJsonPath('rows.3.text', 'Check the trail.');
    expect($preview->json('rows.0.text'))->toContain('Permits received.');
    expect($preview->json('rows.2.text'))->toContain('Direct: G1', 'By Day 3', 'Inspector (R)', 'Site lead (A)');
    $input['risks'][0]['review_day'] = 4;
    $input['risks'][0]['objective_impact'] = ['G1' => 'indirect'];
    $input['risks'][0]['raci'] = ['PL' => 'R', 'QA' => 'A'];
    $input['forecast']['manual'] = ['A' => 'Confirm with supplier.'];
    $preview = $this->postJson($url, $input)->assertOk()->assertJsonPath('rows.1.text', 'Confirm with supplier.');
    expect($preview->json('rows.1.live'))->toContain('Indirect: G1', 'By Day 4', 'Site lead (R)', 'Inspector (A)');
    expect($this->get(route('studio'))->inertiaProps('revision'))->toBe($before);
    $this->post(route('studio.createPlan'), $input)->assertSessionHasNoErrors();
    $created = $this->get(route('studio'));
    expect($created->inertiaProps('elements'))->toEqual($preview->json('elements'));
    expect($created->inertiaProps('summary.1.manual_forecast'))->toBeTrue();
    expect($created->inertiaProps('summary.2.manual_forecast'))->toBeFalse();
});

it('keeps session progress and undo history through malformed setup previews and failed replacements', function (): void {
    $this->withoutVite();
    $this->patch(route('studio.progress'), ['task' => 12, 'kind' => 'day', 'marker' => 5, 'complete' => true])->assertSessionHasNoErrors();
    $before = $this->get(route('studio'))->inertiaProps('revision');
    $input = ['project' => 'Tree Day', 'leader' => 'Mara Cruz', 'objective' => 'Plant trees', 'days' => 10, 'metric' => 'Trees planted', 'target' => 60, 'tasks' => [['title' => 'Prepare soil', 'start' => 1, 'end' => 3]]];

    foreach ([['target' => 0], ['days' => 2], ['tasks' => [null]], ['forecast' => ['manual' => ['X' => 'Unknown risk']]]] as $invalid) {
        $data = array_replace($input, $invalid);
        $this->postJson(route('studio.previewPlan'), $data)->assertUnprocessable();
        $this->post(route('studio.createPlan'), $data)->assertSessionHasErrors();
        expect($this->get(route('studio'))->inertiaProps('revision'))->toBe($before);
    }

    $this->postJson(route('studio.previewPlan'), $input)->assertOk();
    $this->post(route('studio.undo'))->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('rows.11.completed_months', []));
    $this->post(route('studio.createPlan'), $input)->assertSessionHasNoErrors();
    $this->get(route('studio'))->assertInertia(fn (Assert $page) => $page->where('project', 'Tree Day')->where('undoLabel', null));
});

it('compares Task 7 delivery, funding and risk changes between saved sheets', function (): void {
    $this->withoutVite();
    $builder = app(StudioPlanBuilder::class);
    $sheet = fn (array $changes) => $builder->renderDraft(app(OppmYamlLoader::class)->load(config('studio.test_fixture')), $changes);
    $metrics = [['current' => 50000, 'target' => 50000], ['current' => 50000, 'target' => 200000], ['current' => 8, 'target' => 10], ['current' => 3, 'target' => 3]];
    $first = $sheet(['dashboard' => $metrics]);
    $baseline = $metrics;
    foreach ($baseline as $i => &$entry) {
        $entry['label'] = $first->dashboard()[$i]['label'];
        $entry['currency'] = $i < 2;
    }
    unset($entry);
    $metrics[1]['current'] = 125000;
    $metrics[2]['current'] = 9;
    $draft = ['dashboard' => $metrics, 'risks' => [3 => ['status' => 'resolved'], 5 => ['status' => 'pending']]];
    foreach ([2, 3, 5, 6, 7, 10, 11] as $i) {
        $task = $first->initiatives[$i];
        $draft[$i] = ['days' => range($task->start_month, $task->end_month)];
    }
    $reviews = [];
    foreach (['2026-12-21' => $first, '2026-12-28' => $sheet($draft)] as $date => $plan) {
        $reviews[] = ['date' => $date, 'boardSnapshot' => BoardSnapshot::capture($plan, [], $date, true)];
    }
    $initial = ExecutiveNarrative::generate($first, $baseline, null, null);
    expect($initial->text)->toContain('baseline')->not->toContain('125,000');
    $prior = $baseline;
    $prior[2]['current'] = 4;
    $prior[3]['current'] = 1;
    $partial = ExecutiveNarrative::generate($first, $baseline, ['date' => '2026-12-17', 'scoreboard' => $prior], null);
    expect($partial->heading)->toContain('Scoreboard comparison only')
        ->and($partial->text)->toContain('8 of 10', 'up from 4', 'from 1 to 3')->not->toContain('7 more tasks', '125,000');
    $reviews[0]['scoreboard'] = $baseline;
    $draft = ['weeklyReviews' => $reviews];
    $this->withSession([RequireStudioPlan::DRAFT => $draft]);
    $this->getJson(route('studio.compareMeetings', ['earlier' => '2026-12-21', 'later' => '2026-12-28', 'revision' => hash('sha256', StudioPlanBuilder::payload($draft))]))
        ->assertJsonPath('script', fn (string $script): bool => str_contains($script, '7 more tasks') && str_contains($script, '$75,000') && str_contains($script, '$125,000') && str_contains($script, '9 of 10') && str_contains($script, 'hardware suitability') && str_contains($script, 'DRE'))
        ->assertOk()->assertJsonCount(9, 'details')->assertJsonCount(1, 'immediateRisks')->assertJsonPath('immediateRisks.0', $first->risks[2]->title)
        ->assertJsonPath('metrics.Progress.1.delta', 7)
        ->assertJsonPath('metrics.Dashboard.1.delta', 75000)
        ->assertJsonPath('metrics.Dashboard.2.delta', 1)
        ->assertJsonPath('metrics.Risks.0.delta', -1)
        ->assertJsonPath('metrics.Risks.2.delta', 1);
});
