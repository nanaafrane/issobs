<?php

namespace Tests\Feature\Fixtures;

use Illuminate\Routing\Controller;

/** Stands in for a module controller in the route-check tests. */
class AccessDummyController extends Controller
{
    public function index()
    {
        return 'ok';
    }

    public function store()
    {
        return 'ok';
    }
}
