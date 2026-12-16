<?php

namespace Modules\Connector\Http\Controllers\Api;

use Illuminate\Routing\Controller;

class ApiController extends Controller
{
    protected $statusCode;

    protected $perPage;

    public function __construct()
    {
        $this->perPage = 10;
    }

    public function getStatusCode()
    {
        return $this->statusCode;
    }

    public function setStatusCode($statusCode)
    {
        $this->statusCode = $statusCode;

        return $this;
    }

    public function respondUnauthorized($message = 'Unauthorized action.')
    {
        return $this->setStatusCode(403)->respondWithError($message);
    }

    public function respond($data)
    {
        return response()->json($data);
    }

    public function modelNotFoundExceptionResult($e)
    {
        return $this->setStatusCode(404)->respondWithError($e->getMessage());

        // return [
        //         'status' => 404,
        //         'class' => method_exists($e, 'getModel') ? $e->getModel() : '',
        //         'value' => method_exists($e, 'getIds') ? $e->getIds() : '',
        //         'message' =>
        //     ];
    }

    public function otherExceptions($e)
    {
        $msg = is_object($e) ? $e->getMessage() : $e;

        return $this->setStatusCode(400)->respondWithError($msg);

        // return [
        //         'status' => 400,
        //         'message' => $e->getMessage()
        //     ];
    }

    protected function respondWithError($message)
    {
        return response()->json([
            'error' => [
                'message' => $message,
            ],
        ], $this->getStatusCode());
    }

    /**
     * Signed proof that this employee was identified by PIN or login. The
     * cashier keeps it with the shift, so a shift that is uploaded later
     * (after another user signed in) is still recorded for its owner.
     */
    protected function cashierProof($user)
    {
        return hash_hmac('sha256', 'cashier|'.$user->business_id.'|'.$user->id, config('app.key'));
    }

    /**
     * The employee who owns the shift being uploaded. Older cashier versions
     * do not send cashier_user_id; for them it is the signed in user.
     */
    protected function cashierUser($request)
    {
        $user = \Auth::user();
        $cashier_id = $request->input('cashier_user_id');
        if (empty($cashier_id) || $cashier_id == $user->id) {
            return $user;
        }

        $cashier = \App\User::where('business_id', $user->business_id)->find($cashier_id);
        if (empty($cashier) || ! hash_equals($this->cashierProof($cashier), (string) $request->input('cashier_proof'))) {
            \Log::warning('Cashier proof rejected for user '.$cashier_id.', recorded for '.$user->id);

            return $user;
        }

        return $cashier;
    }

    /**
     * Retrieves current passport client from request
     */
    public function getClient()
    {
        $client = request()->user()->token()->client;

        if(!empty($client) && !empty($client->name)){
            return $client->name;
        } else{
            return '';
        }
    }
}
