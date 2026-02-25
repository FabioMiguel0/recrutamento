<?php
require_once __DIR__ . '/../models/User.php';

class AuthController {

    public function login($data) {

        if (!isset($data['email']) || !isset($data['password'])) {
            return ["error" => "Dados incompletos"];
        }

        $userModel = new User();
        $user = $userModel->findByEmail($data['email']);

        if (!$user) {
            return ["error" => "Credenciais inválidas"];
        }

        if (!password_verify($data['password'], $user['password'])) {
            return ["error" => "Credenciais inválidas"];
        }

        if (!$user['is_active']) {
            return ["error" => "Conta desativada"];
        }

        $_SESSION['user'] = [
            "id" => $user['id'],
            "name" => $user['name'],
            "role_id" => $user['role_id']
        ];

        return [
            "success" => true,
            "role_id" => $user['role_id']
        ];
    }
}
