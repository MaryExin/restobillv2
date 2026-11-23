<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/Database.php';

final class InspectableDatabase extends Database
{
    public function port(): int { return $this->port; }
}
$checks = 0;
function portCheck(bool $result, string $label): void
{
    global $checks;
    if (!$result) throw new RuntimeException($label);
    $checks++;
}
$previous = $_ENV;
try {
    $_ENV['DB_HOST'] = '127.0.0.1';
    $_ENV['DB_USER'] = 'standalone';
    $_ENV['DB_PORT'] = '3307';
    portCheck((new InspectableDatabase('127.0.0.1', 'pos', 'standalone', ''))->port() === 3307, 'four-argument login uses local configured port');
    portCheck((new InspectableDatabase('cloud.example', 'pos', 'standalone', ''))->port() === 3306, 'remote host retains its default port');
    portCheck((new InspectableDatabase('127.0.0.1', 'pos', 'other-user', ''))->port() === 3306, 'unrelated connection does not inherit private port');
    portCheck((new InspectableDatabase('127.0.0.1', 'pos', 'standalone', '', 'mysql', '', 3310))->port() === 3310, 'explicit seventh argument wins');
    portCheck((new InspectableDatabase('127.0.0.1', 'pos', 'standalone', '', 3311))->port() === 3311, 'earlier installer numeric fifth argument stays compatible');
    portCheck((new InspectableDatabase('127.0.0.1', 'pos', 'standalone', '', 'mysql', ''))->port() === 3307, 'legacy driver is never interpreted as port zero');
    portCheck((new InspectableDatabase('127.0.0.1', 'pos', 'standalone', '', 'sqlite', ''))->port() === 3307, 'legacy empty sqlite path retains MySQL connection configuration');
    $sqlite = new Database('', '', '', '', 'sqlite', ':memory:');
    portCheck($sqlite->getConnection()->query('SELECT 42')->fetchColumn() === 42, 'explicit SQLite path remains supported');
    portCheck($sqlite->getConnection() === $sqlite->getConnection(), 'connections are cached');
    foreach ([0, 65536, 'not-a-port'] as $invalid) {
        try {
            new Database('127.0.0.1', 'pos', 'standalone', '', 'mysql', '', $invalid);
            throw new RuntimeException('Invalid explicit port was accepted.');
        } catch (InvalidArgumentException $expected) { $checks++; }
    }
} finally {
    $_ENV = $previous;
}
echo "Passed {$checks} database port compatibility checks.\n";
