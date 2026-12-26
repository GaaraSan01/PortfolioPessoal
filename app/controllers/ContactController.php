<?php

class ContactController extends Controller
{
    private $contactModel;

    public function __construct()
    {
        $this->contactModel = $this->model('ContactModel');
    }

    public function index()
    {
        $data = [
            'title' => 'Contato',
            'seoKey' => 'page.contact',
            'metaDescription' => 'Entre em contato com Vinicius Henrique para novos projetos ou parcerias.'
        ];

        $this->view('contact', $data);
    }

    public function send()
    {
        
        if (!$this->isPost()) {
            $this->json([
                'success' => false,
                'message' => 'Método não permitido'
            ], 405);
        }

        try {
        
            if (!empty($_POST['website'])) {
                $this->json([
                    'success' => false,
                    'message' => 'Requisição inválida'
                ], 400);
            }

            
            if (!$this->checkRateLimit()) {
                $this->json([
                    'success' => false,
                    'message' => 'Aguarde alguns segundos antes de enviar novamente'
                ], 429);
            }

            // Texto cru: o escape de HTML é feito no template do e-mail
            $data = [
                'nome' => trim((string)($_POST['nome'] ?? '')),
                'number' => trim((string)($_POST['number'] ?? '')),
                'email' => trim((string)($_POST['email'] ?? '')),
                'mensagem' => trim((string)($_POST['mensagem'] ?? ''))
            ];

            $validation = $this->contactModel->validate($data);

            if (!$validation['valid']) {
                $this->json([
                    'success' => false,
                    'message' => implode('. ', $validation['errors']),
                    'errors' => $validation['errors']
                ], 400);
            }

            try {
                $emailSent = $this->contactModel->sendEmail($data);
            } catch (Throwable $e) { // ex.: mail() desativado na hospedagem lança Error
                error_log('Contact Form Error: ' . $e->getMessage());
                $emailSent = false;
            }

            $stored = false;
            try {
                $this->contactModel->store($data, (bool)$emailSent);
                $stored = true;
            } catch (Throwable $e) {
                error_log('Contact storage error: ' . $e->getMessage());
            }

            if ($emailSent || $stored) {
                $this->registerSubmission();

                $this->contactModel->logSubmission($data, true);

                $this->json([
                    'success' => true,
                    'message' => 'Mensagem enviada! Vou responder no seu e-mail em breve.'
                ]);
            } else {
                $this->contactModel->logSubmission($data, false);
                throw new Exception('Falha ao enviar o email');
            }

        } catch (Exception $e) {
            
            error_log('Contact Form Error: ' . $e->getMessage());

            $this->json([
                'success' => false,
                'message' => ENVIRONMENT === 'development' 
                    ? $e->getMessage() 
                    : 'Erro ao processar sua solicitação. Tente novamente mais tarde.'
            ], 500);
        }
    }

    private function checkRateLimit()
    {
        $ip = $_SERVER['REMOTE_ADDR'];
        $sessionKey = 'last_submit_' . md5($ip);

        if (isset($_SESSION[$sessionKey])) {
            $timeSinceLastSubmit = time() - $_SESSION[$sessionKey];
            return $timeSinceLastSubmit >= RATE_LIMIT_TIME;
        }

        return true;
    }

    private function registerSubmission()
    {
        $ip = $_SERVER['REMOTE_ADDR'];
        $sessionKey = 'last_submit_' . md5($ip);
        $_SESSION[$sessionKey] = time();
    }
}
