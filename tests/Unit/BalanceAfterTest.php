<?php

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Runs the sums of the page in Node, because they happen in the browser.
 *
 * @param  list<array<string, mixed>>  $parts
 * @param  array<string, mixed>  $form
 * @return list<array{name: string, now: string, after: string, below: bool}>
 */
function balancesAfter(array $parts, array $form): array
{
    $accounts = [1 => ['name' => 'Cash', 'balance' => '50000.00'], 2 => ['name' => 'bKash', 'balance' => '100.25']];
    $script = 'import { balancesAfter } from '.json_encode(dirname(__DIR__, 2).'/resources/js/balances.js').';'
        .'const [accounts, parts, form] = JSON.parse(process.argv[1]);'
        .'console.log(JSON.stringify(balancesAfter(accounts, parts, (path) => path.split(".").reduce((value, key) => value?.[key], { form }))));';
    $process = new Process([(new ExecutableFinder)->find('node'), '--input-type=module', '-e', $script, json_encode([$accounts, $parts, $form])]);

    return json_decode($process->mustRun()->getOutput(), true);
}

beforeEach(function () {
    if ((new ExecutableFinder)->find('node') === null) {
        $this->markTestSkipped('Node is not installed.');
    }
});

it('takes a payment off the account and adds what comes in', function (bool $out, string $after) {
    expect(balancesAfter([['out' => $out, 'lines' => 'form.lines', 'amounts' => ['form.amount']]], ['amount' => '15,000', 'lines' => [['money_account_id' => '1', 'amount' => '']]]))
        ->toBe([['name' => 'Cash', 'now' => '৳50,000', 'after' => $after, 'below' => false]]);
})->with([[true, '৳35,000'], [false, '৳65,000']]);

it('reads amounts as the server does, and shows nothing while one is half typed', function (string $typed, ?string $after) {
    $rows = balancesAfter([['out' => true, 'account' => 'form.account', 'amounts' => ['form.amount']]], ['account' => '1', 'amount' => $typed]);

    expect($rows[0]['after'] ?? null)->toBe($after);
})->with([
    ['১৫,০০০', '৳35,000'], ['৳ 1,00,000', '-৳50,000'], ['0.10', '৳49,999.90'],
    ['', null], ['0', null], ['1.', null], ['abc', null], ['-5', null], ['1500,50', null], ['10.005', null], ['9999999999', null],
]);

it('says when an account goes below zero', function () {
    expect(balancesAfter([['out' => true, 'account' => 'form.account', 'amounts' => ['form.amount']]], ['account' => '2', 'amount' => '100.26']))
        ->toBe([['name' => 'bKash', 'now' => '৳100.25', 'after' => '-৳0.01', 'below' => true]]);
});

it('gives each account of a split payment its own line', function () {
    $rows = balancesAfter([['out' => true, 'lines' => 'form.lines', 'amounts' => ['form.amount']]], ['amount' => '1000', 'lines' => [
        ['money_account_id' => '1', 'amount' => '900'], ['money_account_id' => '2', 'amount' => '100'],
    ]]);

    expect(array_column($rows, 'after', 'name'))->toBe(['Cash' => '৳49,100', 'bKash' => '৳0.25']);
});

it('adds up everything that touches the same account', function () {
    $rows = balancesAfter([
        ['out' => true, 'lines' => 'form.paid', 'amounts' => ['form.paid_now']],
        ['out' => true, 'lines' => 'form.extra', 'amounts' => ['form.extra_cost']],
    ], ['paid_now' => '30000', 'extra_cost' => '30000', 'paid' => [['money_account_id' => '1']], 'extra' => [['money_account_id' => '1']]]);

    expect($rows)->toHaveCount(1)->and($rows[0]['after'])->toBe('-৳10,000');
});

it('takes a transfer and its charge from one account and adds the transfer to the other', function () {
    $rows = balancesAfter([
        ['out' => true, 'account' => 'form.from', 'amounts' => ['form.amount', 'form.fee']],
        ['out' => false, 'account' => 'form.to', 'amounts' => ['form.amount']],
    ], ['amount' => '1000', 'fee' => '10', 'from' => '1', 'to' => '2']);

    expect(array_column($rows, 'after', 'name'))->toBe(['Cash' => '৳48,990', 'bKash' => '৳1,100.25']);
});

it('adds up a box for each bill, and takes an amount worked out by the server', function () {
    $bills = [['out' => false, 'account' => 'form.account', 'amounts' => ['form.bills']]];
    $fixed = [['out' => false, 'account' => 'form.account', 'amounts' => [], 'fixed' => '250.50']];

    expect(balancesAfter($bills, ['account' => '1', 'bills' => ['7' => '100', '8' => '', '9' => '20']])[0]['after'])->toBe('৳50,120')
        ->and(balancesAfter($fixed, ['account' => '1'])[0]['after'])->toBe('৳50,250.50');
});
