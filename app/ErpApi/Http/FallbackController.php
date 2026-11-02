<?php

namespace App\ErpApi\Http;

class FallbackController
{
    public function notFound()
    {
        return response()->json(['error' => ['code' => 'NOT_FOUND', 'message' => 'No such endpoint.']], 404);
    }
}
