<?php

/** Gera um ZIP com os dados do site e as imagens, sem depender da extensão zip. */
class Backup
{
    private $file;
    private array $entries = [];

    public static function create(PDO $pdo): string
    {
        $path = tempnam(sys_get_temp_dir(), 'portfolio-backup-');
        if ($path === false) throw new RuntimeException('Não foi possível criar o arquivo temporário.');
        try {
            $backup = new self($path);
            $tables = ['projects', 'posts', 'project_galleries', 'project_display', 'settings', 'contact_messages'];
            $data = [];
            $pdo->beginTransaction();
            try {
                foreach ($tables as $table) {
                    $data[$table] = $pdo->query("SELECT * FROM $table")->fetchAll(PDO::FETCH_ASSOC);
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }

            $backup->add('database.json', json_encode([
                'created_at' => date('c'),
                'tables' => $data,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            if (is_dir(UPLOADS_PATH)) {
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator(UPLOADS_PATH, FilesystemIterator::SKIP_DOTS)
                );
                foreach ($iterator as $file) {
                    if (!$file->isFile() || $file->isLink()) continue;
                    $relative = substr($file->getPathname(), strlen(UPLOADS_PATH) + 1);
                    $content = file_get_contents($file->getPathname());
                    if ($content === false) throw new RuntimeException('Não foi possível ler uma imagem.');
                    $backup->add('uploads/' . str_replace(DIRECTORY_SEPARATOR, '/', $relative), $content);
                }
            }
            $backup->finish();
            return $path;
        } catch (Throwable $e) {
            @unlink($path);
            throw $e;
        }
    }

    private function __construct(string $path)
    {
        $this->file = fopen($path, 'wb');
        if (!$this->file) throw new RuntimeException('Não foi possível abrir o arquivo temporário.');
    }

    private function write(string $data): void
    {
        $length = strlen($data);
        $offset = 0;
        while ($offset < $length) {
            $written = fwrite($this->file, substr($data, $offset));
            if ($written === false || $written === 0) throw new RuntimeException('Erro ao gravar o backup.');
            $offset += $written;
        }
    }

    private function add(string $name, string $content): void
    {
        if (count($this->entries) >= 65535) throw new RuntimeException('Arquivos demais para um único backup.');
        $crc = crc32($content);
        $size = strlen($content);
        $compressed = gzdeflate($content, 6);
        $method = 8;
        if ($compressed === false || strlen($compressed) >= $size) {
            $compressed = $content;
            $method = 0;
        }
        $csize = strlen($compressed);
        $offset = ftell($this->file);
        if ($offset + $csize > 0xFFFFFFFF) throw new RuntimeException('Backup muito grande.');
        $time = (int)((date('G') << 11) | (date('i') << 5) | (date('s') >> 1));
        $date = (int)(((date('Y') - 1980) << 9) | (date('n') << 5) | date('j'));

        $this->write(pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, $method, $time, $date, $crc, $csize, $size, strlen($name), 0));
        $this->write($name);
        $this->write($compressed);
        $this->entries[] = compact('name', 'crc', 'size', 'csize', 'method', 'time', 'date', 'offset');
    }

    private function finish(): void
    {
        $start = ftell($this->file);
        foreach ($this->entries as $e) {
            $this->write(pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50,
                20, 20, 0x0800, $e['method'], $e['time'], $e['date'],
                $e['crc'], $e['csize'], $e['size'], strlen($e['name']),
                0, 0, 0, 0, 0, $e['offset']
            ));
            $this->write($e['name']);
        }
        $size = ftell($this->file) - $start;
        $count = count($this->entries);
        $this->write(pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, $size, $start, 0));
        fclose($this->file);
    }
}
