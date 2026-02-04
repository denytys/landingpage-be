<?php
defined('BASEPATH') or exit('No direct script access allowed');

use chriskacerguis\RestServer\RestController;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

require APPPATH . 'libraries/RestController.php';
require APPPATH . 'libraries/Format.php';

class Auth extends RestController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('session');
    }

    public function login_post()
    {
        $username = $this->post('username');
        $password = $this->post('password');

        if (!$username || !$password) {
            return $this->response([
                "status"  => false,
                "message" => "Username & password wajib diisi"
            ], RestController::HTTP_BAD_REQUEST);
        }

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => 'https://api.karantinaindonesia.go.id/ums/login',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode([
                "username" => $username,
                "password" => $password
            ]),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 15,

            // 🔥 FIX SSL LARAGON (LOCAL)
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);


        $response = curl_exec($ch);
        $err      = curl_error($ch);
        curl_close($ch);

        if ($err) {
            return $this->response([
                'status'  => false,
                'message' => 'Gagal terhubung ke API UMS',
                'error'   => $err
            ], RestController::HTTP_INTERNAL_ERROR);
        }

        $apiRes = json_decode($response, true);

        if (isset($apiRes['status']) && (string)$apiRes['status'] === "200") {

            $userData = $apiRes['data'] ?? [];

            $payload = [
                'iss'  => base_url(),
                'aud'  => 'http://localhost:5173',
                'iat'  => time(),
                'exp'  => time() + 3600,
                'data' => $userData
            ];

            $jwt = JWT::encode($payload, "rahasia_s3cret", 'HS256');

            return $this->response([
                'status'  => true,
                'message' => $apiRes['message'] ?? 'Login berhasil',
                'user'    => $userData,
                'token'   => $jwt,
            ], RestController::HTTP_OK);
        }

        return $this->response([
            'status'  => false,
            'message' => $apiRes['message'] ?? 'Login gagal',
            'raw'     => $apiRes
        ], RestController::HTTP_UNAUTHORIZED);
    }


    public function logout_post()
    {
        $this->session->sess_destroy();
        return $this->response([
            'status'  => true,
            'message' => 'Logout berhasil'
        ], RestController::HTTP_OK);
    }

    public function me_get()
    {
        $authHeader = $this->input->get_request_header('Authorization');
        if ($authHeader) {
            $token = str_replace('Bearer ', '', $authHeader);
            try {
                $decoded = JWT::decode($token, new Key("rahasia_s3cret", 'HS256'));
                return $this->response([
                    'status' => true,
                    'user'   => $decoded->data
                ], 200);
            } catch (Exception $e) {
                return $this->response([
                    'status' => false,
                    'message' => 'Token invalid: ' . $e->getMessage()
                ], 401);
            }
        }
        return $this->response([
            'status' => false,
            'message' => 'Authorization header missing'
        ], 401);
    }
}
