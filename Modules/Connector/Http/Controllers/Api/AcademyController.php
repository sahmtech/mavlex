<?php

namespace Modules\Connector\Http\Controllers\Api;

use App\Services\AcademyService;

/**
 * @group Academy
 * @authenticated
 *
 * The video lessons written by the support team, the same for every business.
 * Each video has a player_url: a page of this site, valid for 12 hours, to open inside the app.
 */
class AcademyController extends ApiController
{
    public function index(AcademyService $service)
    {
        return response()->json(['data' => $service->catalog()]);
    }
}
