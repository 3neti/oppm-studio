<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Yaml\Yaml;

function housingInterpretation(string $goal, int $target = 100, int $months = 18): array
{
    return ['source' => $goal, 'kind' => 'housing', 'target' => $target, 'duration' => ['value' => $months, 'unit' => 'month']];
}

it('normalizes external model replies into the same assessable housing brief', function (string $goal): void {
    Http::preventStrayRequests();
    $response = $this->postJson(route('planning.interpret'), ['goal' => $goal, 'mode' => 'external', 'reply' => json_encode(housingInterpretation($goal))])->assertOk()
        ->assertJsonPath('source', $goal)->assertJsonPath('readiness', 'needs_evidence')
        ->assertJsonPath('question', 'What counts as a completed housing unit?');
    $expected = ['goal' => 'I want to build 100 housing units in 18 months', 'outcome' => ['measure' => 'housing units', 'target' => 100], 'duration' => ['value' => 18, 'unit' => 'month']];
    expect(Yaml::parse($response->json('yaml')))->toBe(['brief' => $expected]);
    $this->call('POST', route('planning.assess'), [], [], [], ['CONTENT_TYPE' => 'application/yaml'], $response->json('yaml'))->assertOk()->assertJsonPath('brief', $expected)->assertJsonPath('next_question.key', 'completion');
})->with(['I want to build 100 housing units in 18 months', 'Can we complete 100 homes within a year and a half?', 'Over the next eighteen months, our goal is to construct one hundred houses.', 'Gusto kong magpatayo ng 100 bahay sa loob ng 18 buwan.']);

it('keeps an ambiguous goal incomplete and asks a question', function (): void {
    $goal = 'Build around 100 homes by next year';
    $question = 'What exact target and elapsed duration should we use?';
    $response = $this->postJson(route('planning.interpret'), ['goal' => $goal, 'mode' => 'external', 'reply' => json_encode(['source' => $goal, 'kind' => 'discovery', 'question' => $question])])->assertOk()->assertJsonPath('question', $question);
    expect(Yaml::parse($response->json('yaml')))->toBe(['brief' => ['goal' => $goal]]);
});

it('keeps a provider disabled until configured and handles failures without exposing credentials', function (): void {
    config(['services.planning_llm.model' => null]);
    Http::fake(['*' => Http::response('sensitive diagnostic', 503)]);
    $input = ['mode' => 'connected', 'goal' => 'Build a house'];
    $this->postJson(route('planning.interpret'), $input)->assertUnprocessable();
    Http::assertNothingSent();
    config(['services.planning_llm' => ['url' => 'https://model.example/chat/completions', 'model' => 'test', 'key' => 'secret-token']]);
    $this->postJson(route('planning.interpret'), $input)->assertUnprocessable()->assertDontSee('secret-token')->assertDontSee('sensitive diagnostic');
});

it('sends only instructions and the goal to the configured model on explicit request', function (): void {
    config(['services.planning_llm' => ['url' => 'https://model.example/chat/completions', 'model' => 'test', 'key' => 'secret-token']]);
    $goal = 'Deliver forty homes over six months.';
    Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode(housingInterpretation($goal, 40, 6))]]]])]);
    $this->postJson(route('planning.interpret'), ['mode' => 'connected', 'goal' => $goal, 'private' => 'do not send'])->assertOk()->assertJsonPath('brief.outcome.target', 40)->assertJsonPath('brief.duration.value', 6);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer secret-token') && $request['model'] === 'test' && json_decode($request['messages'][1]['content'], true) === ['goal' => $goal] && ! str_contains($request->body(), 'do not send'));
});

it('rejects invalid, stale, conflicting and overreaching replies', function (): void {
    $goal = 'Build 100 homes in 18 months';
    $valid = housingInterpretation($goal);
    foreach (['invalid', json_encode($valid + ['baseline' => 0]), json_encode(housingInterpretation('Other goal')), json_encode(housingInterpretation($goal, 55)), json_encode(housingInterpretation($goal, 0)), json_encode(housingInterpretation($goal, 100, 12))] as $reply) {
        $this->postJson(route('planning.interpret'), compact('goal', 'reply') + ['mode' => 'external'])->assertUnprocessable();
    }
});

it('scopes the OpenAI credential to its chat endpoint and preserves the fallback', function (string $url, ?string $fallback, ?string $openai, ?string $expected): void {
    config(['services.openai.key' => $openai, 'services.planning_llm' => ['url' => $url, 'model' => 'test', 'key' => $fallback]]);
    $goal = 'Build 100 homes in 18 months';
    Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode(housingInterpretation($goal))]]]])]);
    $this->postJson(route('planning.interpret'), ['mode' => 'connected', 'goal' => $goal])->assertOk();
    Http::assertSent(fn (Request $request): bool => $request->url() === $url && ($expected === null ? ! $request->hasHeader('Authorization') : $request->hasHeader('Authorization', 'Bearer '.$expected)));
})->with([
    ['https://api.openai.com/v1/chat/completions', 'legacy', 'primary', 'primary'],
    ['https://api.openai.com/v1/chat/completions', 'legacy', null, 'legacy'],
    ['https://model.example/chat/completions', null, 'primary', null],
    ['https://model.example/chat/completions', 'custom', 'primary', 'custom'],
]);

it('preserves partial facts and the discovery question through assessment', function (string $goal, array $fields): void {
    $question = 'What still needs confirmation?';
    $reply = ['source' => $goal, 'kind' => 'brief', 'fields' => $fields, 'question' => $question];
    unset($fields['progress_quote']);
    $response = $this->postJson(route('planning.interpret'), ['goal' => $goal, 'mode' => 'external', 'reply' => json_encode($reply)])->assertOk()->assertJsonPath('question', $question);
    $expected = ['goal' => $goal] + $fields;
    expect(Yaml::parse($response->json('yaml'))['brief'])->toEqual($expected);
    $this->call('POST', route('planning.assess'), [], [], [], ['CONTENT_TYPE' => 'application/yaml'], $response->json('yaml'))->assertOk()->assertJsonPath('brief', $expected);
})->with([
    ['Deliver 500 books by December 2028', ['deadline' => '2028-12', 'outcome' => ['measure' => 'books', 'target' => 500]]],
    ['Build 100 houses in 18 months with a ₱150 million budget', ['duration' => ['value' => 18, 'unit' => 'month'], 'outcome' => ['measure' => 'housing units', 'target' => 100], 'constraints' => ['budget' => ['amount' => 150000000, 'currency' => 'PHP']]]],
    ['Build 100 houses. Already completed 20.', ['outcome' => ['measure' => 'housing units', 'target' => 100, 'baseline' => 20], 'progress_quote' => '20']],
    ['Two crews produce two houses each monthly', ['constraints' => ['crews' => 2, 'units_per_crew_month' => 2]]],
    ['Launch a flying bicycle in three years', ['duration' => ['value' => 3, 'unit' => 'year']]],
]);

it('rejects unsupported progress, invalid constraints and invented fields', function (array $fields): void {
    $goal = 'Build 100 houses';
    $reply = ['source' => $goal, 'kind' => 'brief', 'fields' => $fields, 'question' => 'When?'];
    $this->postJson(route('planning.interpret'), ['mode' => 'external', 'goal' => $goal, 'reply' => json_encode($reply)])->assertUnprocessable();
})->with([
    [['outcome' => ['baseline' => 0]]],
    [['outcome' => ['baseline' => 0], 'progress_quote' => '100']],
    [['outcome' => ['completion' => 'December 2028']]],
    [['deadline' => '2028-13']],
    [['start_date' => '2029-01-01', 'deadline' => '2028-12']],
    [['constraints' => ['budget' => ['amount' => -1, 'currency' => 'PHP']]]],
    [['constraints' => ['budget' => ['amount' => 1, 'currency' => 'pesos']]]],
]);
