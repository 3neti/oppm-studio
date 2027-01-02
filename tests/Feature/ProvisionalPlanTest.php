<?php

use Symfony\Component\Yaml\Yaml;

function provisionalPreviewInput(): array
{
    $base = public_path('agents/examples/v1/briefs/flying-bicycle-');

    return ['brief' => file_get_contents($base.'investors.yaml'), 'proposal' => file_get_contents($base.'proposal.yaml'), 'format' => 'sheet'];
}

it('renders an unsaved 36 month investor proposal and A3 PDF', function (): void {
    $input = provisionalPreviewInput();
    $response = $this->postJson(route('planning.preview'), $input)->assertOk();
    $text = implode(' ', array_column($response->json('elements'), 'text'));
    expect($text)->toContain('Month 36', 'AI PROPOSAL', 'CONFIRMED', 'potential investors', 'Proposed', 'Review M32', 'Verified', 'Check')->not->toContain('Not started');
    $input['format'] = 'pdf';
    $pdf = $this->postJson(route('planning.preview'), $input)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($pdf->getContent())->toStartWith('%PDF');
});

it('rejects changed decisions and invented progress', function (string $from, string $to): void {
    $input = provisionalPreviewInput();
    $input['proposal'] = str_replace($from, $to, $input['proposal']);
    $this->postJson(route('planning.preview'), $input)->assertUnprocessable();
})->with([['potential investors', 'buyers'], ['months: 36', 'months: 35'], ['current: 0', 'current: 1'], ['status: pending', 'status: resolved'], ['end: 36', 'end: 37']]);

it('opens a reviewed monthly plan through the editable Studio import without recording progress', function (): void {
    $this->withoutVite();
    $input = provisionalPreviewInput();
    $input['format'] = 'day0';
    $input['month'] = '2027-01';
    $input['leader'] = 'Demo lead';
    $document = Yaml::parse($input['proposal']);
    $document['proposal']['initiatives'][0]['title'] = 'Interview five potential investors';
    array_pop($document['proposal']['initiatives']);
    $input['proposal'] = json_encode($document, JSON_THROW_ON_ERROR);
    $day = $this->postJson(route('planning.preview'), $input)->assertOk()->json('yaml');
    $plan = Yaml::parse($day)['oppm'];
    expect($plan['timeline']['end_date'])->toBe('2029-12-31')->and($plan['initiatives'])->toHaveCount(14);
    $this->post(route('studio.importYaml'), ['yaml' => $day])->assertSessionHasNoErrors()->assertRedirect(route('studio'));
    $studio = $this->get(route('studio'))->assertOk();
    expect($studio->inertiaProps('rows.0.title'))->toBe('Interview five potential investors')->and($studio->inertiaProps('rows.0.completed_months'))->toBe([])->and($studio->inertiaProps('dates.35'))->toBe('Dec 29');
    expect($studio->inertiaProps('calendarLabels.0'))->toBe('Jan 2027');
    $progress = ['task' => 1, 'kind' => 'day', 'marker' => 1, 'complete' => true];
    $this->patch(route('studio.progress'), $progress)->assertSessionHasNoErrors();
    $updated = $this->get(route('studio'))->assertOk();
    expect($updated->inertiaProps('rows.0.completed_months'))->toBe([1])->and($updated->inertiaProps('rows.0.completed_key_results'))->toBe([])->and($updated->inertiaProps('rows.1.completed_months'))->toBe([]);
    $progress['complete'] = false;
    $this->patch(route('studio.progress'), $progress)->assertSessionHasNoErrors();
    expect($this->get(route('studio'))->inertiaProps('rows.0.completed_months'))->toBe([]);

});
