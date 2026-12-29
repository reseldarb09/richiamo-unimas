<?php
if (!function_exists('getCartItemCount')) {
    function getCartItemCount(array $sessionData = []): int {
        if (empty($sessionData) && isset($_SESSION) && is_array($_SESSION)) {
            $sessionData =$_SESSION;
        }

        $count = 0;
        if (!empty($sessionData['cart']) && is_array($sessionData['cart'])) {
            foreach ($sessionData['cart'] as$item) {
                $count += max(1, (int) ($item['quantity'] ?? 1));
            }
        }

        if (isset($_SESSION) && is_array($_SESSION)) {
            $_SESSION['cart_count'] =$count;
        }
        $GLOBALS['cartCount'] =$count;

        return $count;
    }
}
