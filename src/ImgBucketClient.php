<?php

declare(strict_types=1);

namespace Zediz\Frieren;

use CURLFile;
use RuntimeException;

class ImgBucketClient
{
    private string $baseUrl;
    private string $token;

    public function __construct(string $baseUrl, string $token)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->token   = $token;
    }

    /**
     * Sube una imagen/archivo al bucket.
     *
     * @param string $filePath  Ruta local del archivo, ej: $_FILES['foto']['tmp_name']
     * @param string $filename  Nombre original del archivo, ej: $_FILES['foto']['name']
     * @param string $destPath  Carpeta destino en el bucket, ej: "proyectoA/imagenes"
     * @return array            Respuesta del bucket con 'path', 'filename', 'size', 'mime'
     * @throws RuntimeException
     */
    public function upload(string $filePath, string $filename, string $destPath): array
    {
        $response = $this->request('/api/files/upload', [
            'file' => new CURLFile($filePath, mime_content_type($filePath) ?: 'application/octet-stream', $filename),
            'path' => $destPath,
        ]);

        return $response['data'];
    }

    /**
     * Mueve un archivo dentro del bucket de una ruta a otra.
     *
     * @param string $source  Ruta relativa origen, ej: "proyectoA/imagenes/foto.jpg"
     * @param string $dest    Carpeta destino,      ej: "proyectoB/archivos"
     * @return array          Respuesta con 'source', 'path', 'filename'
     * @throws RuntimeException
     */
    public function move(string $source, string $dest): array
    {
        $response = $this->request('/api/files/move', [
            'source' => $source,
            'dest'   => $dest,
        ], json: true);

        return $response['data'];
    }

    /**
     * Elimina un archivo del bucket.
     *
     * @param string $path  Ruta relativa del archivo, ej: "proyectoA/imagenes/foto.jpg"
     * @return array        Respuesta con 'path', 'filename'
     * @throws RuntimeException
     */
    public function delete(string $path): array
    {
        $response = $this->request('/api/files/delete', [
            'path' => $path,
        ], json: true);

        return $response['data'];
    }

    private function request(string $endpoint, array $body, bool $json = false): array
    {
        $curl = curl_init($this->baseUrl . $endpoint);

        if ($curl === false) {
            throw new RuntimeException("No se pudo inicializar cURL para: {$endpoint}");
        }

        $headers = ['Authorization: Bearer ' . $this->token];

        if ($json) {
            $headers[] = 'Content-Type: application/json';
            $postBody  = json_encode($body);
        } else {
            $postBody = $body;
        }

        curl_setopt_array($curl, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postBody,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
        ]);

        $raw  = curl_exec($curl);
        $code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $err  = curl_error($curl);
        curl_close($curl);

        if ($err) {
            error_log("Frieren cURL Error ({$endpoint}): {$err}");
            throw new RuntimeException("cURL error: {$err}");
        }

        $data = json_decode((string) $raw, true);

        if (!($data['success'] ?? false)) {
            $errorMessage = $data['message'] ?? "Error HTTP {$code}";
            error_log("Frieren API Error ({$endpoint}) - HTTP {$code}: {$errorMessage}");
            error_log("Frieren API Raw Response: " . print_r($raw, true));
            throw new RuntimeException($errorMessage);
        }

        return $data;
    }
}
