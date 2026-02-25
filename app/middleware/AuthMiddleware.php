<?php

class AuthMiddleware {

    public static function check() {
        if (!isset($_SESSION['user'])) {
            http_response_code(401);
            echo json_encode(["error" => "Não autenticado"]);
            exit;
        }
    }

    public static function requireRole($roles = []) {
        self::check();

        if (!in_array($_SESSION['user']['role_id'], $roles)) {
            http_response_code(403);
            echo json_encode(["error" => "Acesso negado"]);
            exit;
        }
    }
}
