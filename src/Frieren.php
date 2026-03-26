<?php

declare(strict_types=1);

namespace Zediz\Frieren;

use Exception;
use PHPMailer\PHPMailer\PHPMailer;

class Frieren {
    // -------------------------------------------------------------------------
    // FILES
    // -------------------------------------------------------------------------

    /**
     * Sube un archivo al bucket de almacenamiento.
     *
     * @param array  $files $_FILES del request
     * @param string $path  Subcarpeta destino dentro de FILE_STORAGE_FOLDER
     * @return array        Respuesta del bucket con 'path', 'filename', 'size', 'mime'
     */
    public static function saveFile(array $files, string $path): array {
        $bucket = new ImgBucketClient(
            baseUrl: $_ENV['FILE_BASE_URL'],
            token: $_ENV['FILE_STORAGE_PASSWORD']
        );

        return $bucket->upload(
            filePath: $files['foto']['tmp_name'],
            filename: $files['foto']['name'],
            destPath: $_ENV['FILE_STORAGE_FOLDER'] . $path
        );
    }

    /**
     * Mueve un archivo ya guardado dentro del bucket.
     *
     * @param string $source Ruta relativa origen dentro de FILE_STORAGE_FOLDER
     * @param string $dest   Ruta relativa destino dentro de FILE_STORAGE_FOLDER
     * @return array         Respuesta con 'source', 'path', 'filename'
     */
    public static function moveFile(string $source, string $dest): array {
        $bucket = new ImgBucketClient(
            baseUrl: $_ENV['FILE_BASE_URL'],
            token: $_ENV['FILE_STORAGE_PASSWORD']
        );

        return $bucket->move(
            source: $_ENV['FILE_STORAGE_FOLDER'] . $source,
            dest: $_ENV['FILE_STORAGE_FOLDER'] . $dest
        );
    }

    /**
     * Elimina un archivo del bucket.
     *
     * @param string $path Ruta completa del archivo en el bucket
     * @return array       Respuesta con 'path', 'filename'
     */
    public static function deleteFile(string $path): array {
        error_log($path);

        $bucket = new ImgBucketClient(
            baseUrl: $_ENV['FILE_BASE_URL'],
            token: $_ENV['FILE_STORAGE_PASSWORD']
        );

        return $bucket->delete(path: $path);
    }

    // -------------------------------------------------------------------------
    // EMAIL
    // -------------------------------------------------------------------------

    /**
     * Envía correos electrónicos.
     *
     * @param array  $recipients Destinatarios, formato: ['Nombre' => 'correo@dominio.com']
     * @param string $subject    Asunto
     * @param string $body       Cuerpo del mensaje en HTML
     * @return bool
     */
    public static function sendEmail(array $recipients, string $subject, string $body): bool {
        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->CharSet   = 'UTF-8';
            $mail->Host      = $_ENV['HOST'] ?? '';
            $mail->SMTPAuth  = true;
            $mail->Username  = $_ENV['EMAIL'] ?? '';
            $mail->Password  = $_ENV['EMAIL_PASSWORD'] ?? '';
            $mail->Port      = (int) ($_ENV['PORT'] ?? 587);

            if ($mail->Port === 465) {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($mail->Port === 587) {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            }

            $mail->setFrom($_ENV['EMAIL'] ?? '', $_ENV['SENDER_NAME'] ?? '');

            $isProduction = filter_var($_ENV['PRODUCTION'] ?? false, FILTER_VALIDATE_BOOLEAN);

            if (!$isProduction) {
                $testEmail = $_ENV['TEST_EMAIL'] ?? '';
                if (filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
                    $mail->addAddress($testEmail);
                } else {
                    error_log('Frieren Mailer Error: TEST_EMAIL no válido en servidor No-Producción.');
                }
            } else {
                foreach ($recipients as $name => $email) {
                    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $mail->addAddress($email, is_string($name) ? $name : '');
                    }
                }

                $qcEmail = $_ENV['QC_EMAIL'] ?? '';
                if (filter_var($qcEmail, FILTER_VALIDATE_EMAIL)) {
                    $mail->addBCC($qcEmail);
                }
            }

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $body;

            $mail->send();

            return true;
        } catch (Exception $e) {
            error_log("El correo no pudo ser enviado. Error de Mailer: {$mail->ErrorInfo}");

            return false;
        }
    }

    /**
     * Procesa un template de email reemplazando marcadores por sus valores.
     * Los templates deben estar en la carpeta 'email_templates' en la raíz del proyecto.
     *
     * @param string $templateName Nombre de la plantilla (con o sin extensión .html)
     * @param array  $replacements Arreglo asociativo de reemplazos, ej: ['||NAME||' => 'Hiram']
     * @return string              Template procesado como string
     * @throws Exception           Si el archivo de la plantilla no existe
     */
    public static function parseEmailTemplate(string $templateName, array $replacements): string {
        if (pathinfo($templateName, PATHINFO_EXTENSION) === '') {
            $templateName .= '.html';
        }

        // If installed via Composer, __DIR__ will be inside vendor/; navigate above it
        $vendorPos = strpos(__DIR__, DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR);
        if ($vendorPos !== false) {
            $projectRoot = substr(__DIR__, 0, $vendorPos);
        } else {
            // Standalone/dev mode: traverse up looking for composer.json
            $projectRoot = __DIR__;
            while (!file_exists($projectRoot . '/composer.json') && $projectRoot !== dirname($projectRoot)) {
                $projectRoot = dirname($projectRoot);
            }

            if (!file_exists($projectRoot . '/composer.json') && !empty($_SERVER['DOCUMENT_ROOT'])) {
                $projectRoot = $_SERVER['DOCUMENT_ROOT'];
            }
        }

        $templatePath = rtrim($projectRoot, '/') . '/email_templates/' . $templateName;

        if (!file_exists($templatePath)) {
            throw new Exception("No se encontró el template de correo: {$templateName}");
        }

        $templateContent = (string) file_get_contents($templatePath);

        $normalizedReplacements = [];
        foreach ($replacements as $key => $value) {
            if (!str_starts_with($key, '||') || !str_ends_with($key, '||')) {
                $key = '||' . trim($key, '|') . '||';
            }
            $normalizedReplacements[$key] = $value;
        }

        return str_replace(
            array_keys($normalizedReplacements),
            array_values($normalizedReplacements),
            $templateContent
        );
    }
}
