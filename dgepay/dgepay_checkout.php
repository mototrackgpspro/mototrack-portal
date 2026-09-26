<?php
// Hide PHP HTML warnings so they don't break the JSON response
error_reporting(0); 
ini_set('display_errors', 0);
header('Content-Type: application/json');

include_once 'db_config.php';
$input = json_decode(file_get_contents("php://input"));

if(!empty($input->user_id)) {
    $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$input->user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if($user) {
        // YOUR LIVE CREDENTIALS
        $client_id = "9dc73ce708242a9bdc8dc0b914bf5bc";
        $secret_key = "980b79c778507cd2";
        $api_key = "b68dadb220a84859807b3fca14638d9d";
        
        // SWITCHED TO LIVE DGEPAY PRODUCTION SERVER
        $base_url = "https://api.dgepay.net/dipon/v3"; 

        // 1. Authentication Request
        $ch = curl_init("$base_url/payment_gateway/authenticate");
        $auth_payload = json_encode(["client_id" => $client_id, "client_secret" => $secret_key]);
        
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $auth_payload);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 12); 
        // Removed the dummy "Andrew" Basic Auth header. Only JSON type is needed.
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json'
        ]);
        
        $auth_res = curl_exec($ch);
        $auth_error = curl_error($ch);
        curl_close($ch);

        if ($auth_error) {
            echo json_encode(["status"=>"error", "message"=>"Connection to DGEPay failed: " . $auth_error]);
            exit;
        }

        $auth_data = json_decode($auth_res, true);
        
        // If Auth Successful
        if(isset($auth_data['success']) && $auth_data['success'] == 1 && !empty($auth_data['data']['access_token'])) {
            $access_token = $auth_data['data']['access_token'];

            $tran_id = "FCOMIFY_" . time() . "_" . $user['id'];
            $update = $conn->prepare("UPDATE users SET trxId = ? WHERE id = ?");
            $update->execute([$tran_id, $user['id']]);

            // 2. Prepare Payment Payload (Strictly matching PDF)
            $payment_payload = [
                "amount" => (float)$user['amount'],
                "customer_token" => null,
                "note" => "FCOMIFY Subscription",
                "payee_information" => [
                    "dial_code" => "+880",
                    "phone_number" => preg_replace('/[^0-9]/', '', $user['phone'])
                ],
                "payment_method" => null,
                "redirect_url" => "https://app.fcomify.com/api/payment_success.php",
                "unique_txn_id" => $tran_id
            ];

            // 3. Generate HMAC SHA256 Signature
            function sortArrayByKey(&$array) {
                ksort($array);
                foreach ($array as &$value) { if (is_array($value)) { sortArrayByKey($value); } }
            }
            sortArrayByKey($payment_payload);

            $json_body = json_encode($payment_payload, JSON_UNESCAPED_SLASHES);
            
            // Generate the string exactly as shown on PDF Page 6
            $signature_base = str_replace(['{', '}', '"', ':', ' ', ','], '', $json_body);
            $signature = base64_encode(hash_hmac('sha256', $signature_base, $api_key, true));

            // 4. Send Initiate Payment Request
            $ch2 = curl_init("$base_url/payment_gateway/initiate_payment");
            curl_setopt($ch2, CURLOPT_POST, 1);
            curl_setopt($ch2, CURLOPT_POSTFIELDS, $json_body);
            curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch2, CURLOPT_TIMEOUT, 15);
            curl_setopt($ch2, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $access_token,
                'Signature: ' . $signature
            ]);
            
            $pay_res = curl_exec($ch2);
            $pay_error = curl_error($ch2);
            curl_close($ch2);

            if ($pay_error) {
                echo json_encode(["status"=>"error", "message"=>"Connection to DGEPay Checkout failed: " . $pay_error]);
                exit;
            }

            $pay_data = json_decode($pay_res, true);

            if(isset($pay_data['success']) && $pay_data['success'] == 1 && !empty($pay_data['data']['webview_url'])) {
                echo json_encode(["status"=>"success", "payment_url" => $pay_data['data']['webview_url']]);
            } else {
                echo json_encode(["status"=>"error", "message"=>"DGEPay rejected the checkout request.", "debug"=>$pay_res]);
            }
            
        } else {
            // Give us the exact reason Auth failed
            echo json_encode(["status"=>"error", "message"=>"DGEPay Authentication Blocked.", "debug"=>$auth_res]);
        }
    } else { echo json_encode(["status"=>"error", "message"=>"User not found"]); }
} else { echo json_encode(["status"=>"error", "message"=>"Missing User ID"]); }
?>