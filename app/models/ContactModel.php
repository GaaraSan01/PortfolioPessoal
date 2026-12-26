<?php

class ContactModel extends Model
{

    public function validate($data)
    {
        $errors = [];

        
        if (empty($data['nome'])) {
            $errors['nome'] = 'Informe seu nome';
        } elseif (!$this->validateName($data['nome'])) {
            $errors['nome'] = 'Nome inválido';
        } elseif (!$this->validateMaxLength($data['nome'], 50)) {
            $errors['nome'] = 'Nome ultrapassa o limite máximo de 50 caracteres';
        }

        if (empty($data['number'])) {
            $errors['number'] = 'Informe seu WhatsApp ou telefone';
        } elseif (!$this->validateNumber($data['number'])) {
            $errors['number'] = 'Use DDD + número, ex.: (41) 99999-9999';
        }

        if (empty($data['email'])) {
            $errors['email'] = 'Informe seu e-mail';
        } elseif (!$this->validateEmail($data['email'])) {
            $errors['email'] = 'Confira o e-mail, ex.: nome@empresa.com';
        }

        if (empty($data['mensagem'])) {
            $errors['mensagem'] = 'Escreva sua mensagem';
        } elseif (!$this->validateMinLength($data['mensagem'], 10)) {
            $errors['mensagem'] = 'Escreva pelo menos 10 caracteres';
        } elseif (!$this->validateMaxLength($data['mensagem'], 1000)) {
            $errors['mensagem'] = 'Mensagem ultrapassa o limite máximo de 1000 caracteres';
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors
        ];
    }

    public function sendEmail($data)
    {
        $to = EMAIL_TO;
        $subject = '[' . APP_NAME . '] Nova mensagem de contato';
        
        $htmlBody = $this->getEmailTemplate($data);

        // CR/LF no nome permitiria injetar cabeçalhos (Bcc:, etc.) no mail()
        $replyName = preg_replace('/[\r\n\x00-\x1F]+/', ' ', $data['nome']);

        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . EMAIL_FROM_NAME . ' <' . EMAIL_FROM . '>',
            'Reply-To: "' . addcslashes($replyName, '"\\') . '" <' . $data['email'] . '>',
            'X-Mailer: PHP/' . phpversion(),
            'X-Priority: 1',
            'Importance: High'
        ];

        return mail($to, $subject, $htmlBody, implode("\r\n", $headers));
    }

    private function getEmailTemplate($data)
    {
        ob_start();
        require VIEWS_PATH . '/emails/contact.php';
        return ob_get_clean();
    }

    const RETENTION_DAYS = 180;

    public static function prune(PDO $pdo): void
    {
        $pdo->prepare('DELETE FROM contact_messages WHERE created_at < ?')
            ->execute([date('Y-m-d H:i:s', strtotime('-' . self::RETENTION_DAYS . ' days'))]);
    }

    public function store(array $data, bool $emailSent): void
    {
        $pdo = Database::getInstance();
        self::prune($pdo);
        $pdo->prepare('INSERT INTO contact_messages (name, email, phone, message, email_sent, is_read, created_at) VALUES (?, ?, ?, ?, ?, 0, ?)')
            ->execute([$data['nome'], $data['email'], $data['number'], $data['mensagem'], $emailSent ? 1 : 0, date('Y-m-d H:i:s')]);
    }

    public function logSubmission($data, $success)
    {
        $logFile = ROOT . '/contact-log.txt';
        $logEntry = sprintf(
            "[%s] IP: %s | Email: %s | Nome: %s | Status: %s\n",
            date('Y-m-d H:i:s'),
            $_SERVER['REMOTE_ADDR'],
            $data['email'],
            $data['nome'],
            $success ? 'SUCCESS' : 'FAILED'
        );

        // Sem e-mail, o log é a única cópia da mensagem; JSON mantém tudo em uma linha
        if (!$success) {
            $logEntry .= json_encode($data, JSON_UNESCAPED_UNICODE) . "\n";
        }

        file_put_contents($logFile, $logEntry, FILE_APPEND);
    }
}
