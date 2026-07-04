<?php

class JsonDB {
    private string $promptsFile;
    private string $devicesFile;

    public function __construct() {
        $dataDir = __DIR__ . '/data';
        if (!is_dir($dataDir)) {
            mkdir($dataDir, 0777, true);
        }
        $this->promptsFile = $dataDir . '/prompts.json';
        $this->devicesFile = $dataDir . '/devices.json';
        foreach ([$this->promptsFile, $this->devicesFile] as $f) {
            if (!file_exists($f)) {
                file_put_contents($f, json_encode(['records' => []], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            }
        }
    }

    private function read(string $file): array {
        $content = file_get_contents($file);
        $data = json_decode($content, true);
        return $data['records'] ?? [];
    }

    private function write(string $file, array $records): void {
        file_put_contents($file, json_encode(['records' => $records], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    }

    // ========== prompts 操作 ==========

    public function insertPrompt(array $data): int {
        $records = $this->read($this->promptsFile);
        $maxId = 0;
        foreach ($records as $r) { $maxId = max($maxId, $r['id']); }
        $id = $maxId + 1;
        $record = [
            'id' => $id,
            'content' => $data['content'],
            'font_size' => (int)($data['font_size'] ?? 160),
            'speed' => (int)($data['speed'] ?? 2500),
            'mirror' => (int)($data['mirror'] ?? 0),
            'chars_per_line' => (int)($data['chars_per_line'] ?? 0),
            'created_at' => date('Y-m-d H:i:s'),
            'is_current' => true
        ];
        foreach ($records as &$r) { $r['is_current'] = false; }
        $records[] = $record;
        $this->write($this->promptsFile, $records);
        return $id;
    }

    public function getLatestPrompt(): ?array {
        $records = $this->read($this->promptsFile);
        foreach ($records as $r) {
            if (!empty($r['is_current'])) return $r;
        }
        usort($records, fn($a,$b) => $b['id'] - $a['id']);
        return $records[0] ?? null;
    }

    public function getAllPrompts(): array {
        $records = $this->read($this->promptsFile);
        usort($records, fn($a,$b) => $b['id'] - $a['id']);
        return $records;
    }

    public function setCurrentPrompt(int $id): void {
        $records = $this->read($this->promptsFile);
        foreach ($records as &$r) {
            $r['is_current'] = ($r['id'] === $id);
        }
        $this->write($this->promptsFile, $records);
    }

    public function deletePrompt(int $id): void {
        $records = $this->read($this->promptsFile);
        $records = array_filter($records, fn($r) => $r['id'] !== $id);
        $this->write($this->promptsFile, array_values($records));
    }

    public function updatePrompt(int $id, array $data): void {
        $records = $this->read($this->promptsFile);
        foreach ($records as &$r) {
            if ($r['id'] === $id) {
                foreach ($data as $k => $v) {
                    if (array_key_exists($k, $r)) $r[$k] = $v;
                }
                break;
            }
        }
        $this->write($this->promptsFile, $records);
    }

    public function getPromptById(int $id): ?array {
        $records = $this->read($this->promptsFile);
        foreach ($records as $r) {
            if ($r['id'] === $id) return $r;
        }
        return null;
    }

    // ========== devices 操作 ==========

    public function getOnlineDevices(): array {
        $records = $this->read($this->devicesFile);
        $online = [];
        $cutoff = time() - 300;
        foreach ($records as $r) {
            if (strtotime($r['last_seen'] ?? '') >= $cutoff) {
                $online[] = $r;
            }
        }
        return $online;
    }

    public function registerDevice(array $data): void {
        $records = $this->read($this->devicesFile);
        $found = false;
        foreach ($records as &$r) {
            if ($r['device_name'] === $data['device_name']) {
                $r['ip_address'] = $data['ip_address'];
                $r['device_type'] = $data['device_type'] ?? $r['device_type'];
                $r['last_seen'] = date('Y-m-d H:i:s');
                $found = true;
                break;
            }
        }
        if (!$found) {
            $records[] = [
                'device_name' => $data['device_name'],
                'device_type' => $data['device_type'] ?? 'display',
                'ip_address' => $data['ip_address'],
                'last_seen' => date('Y-m-d H:i:s'),
            ];
        }
        $this->write($this->devicesFile, $records);
    }
}
