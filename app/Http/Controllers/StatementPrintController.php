<?php

namespace App\Http\Controllers;

use App\Models\OwnerStatement;
use App\Settlement\StatementService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class StatementPrintController
{
    public function __invoke(OwnerStatement $statement, StatementService $service): Response
    {
        Gate::authorize('view', $statement);

        return response()->view('settlement.print', [
            'statement' => $statement->load(['owner', 'payout']), ...$service->report($statement),
        ])->header('Cache-Control', 'private, no-store');
    }
}
