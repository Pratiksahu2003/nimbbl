<?php

namespace Nimbbl\Laravel\Contracts;

use Illuminate\Http\Request;

interface HandlesNimbblWebhooks
{
    /**
     * Handle a verified Nimbbl webhook event.
     *
     * @param  array<string, mixed>  $payload
     */
    public function handleNimbblWebhook(Request $request, array $payload): mixed;
}
