<?php

namespace Modules\Settings\Http\Controllers;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\DbDumper\Databases\PostgreSql;

class DatabaseManagerController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('settings/development/db-manager');
    }

    public function download(Request $request, string $connection)
    {
        try {
            $path = $this->dumpDatabase($connection);

            return response()->download($path)->deleteFileAfterSend(true);
        } catch (Exception $e) {
            Log::error("Failed to dump database {$connection}: ".$e->getMessage());

            return back()->with('error', 'Failed to dump database: '.$e->getMessage());
        }
    }

    public function upload(Request $request, string $connection)
    {
        $request->validate([
            'sql_file' => ['required', 'file', 'mimetypes:text/plain,application/sql,text/x-sql', 'max:512000'], // max 500MB
        ]);

        try {
            $file = $request->file('sql_file');
            $path = $file->getRealPath();

            $this->restoreDatabase($connection, $path);

            return back()->with('success', 'Database restored successfully.');
        } catch (Exception $e) {
            Log::error("Failed to restore database {$connection}: ".$e->getMessage());

            return back()->with('error', 'Failed to restore database: '.$e->getMessage());
        }
    }

    private function dumpDatabase(string $connection): string
    {
        $config = Config::get("database.connections.{$connection}");
        if (! $config) {
            throw new Exception("Database connection '{$connection}' not found.");
        }

        if ($config['driver'] !== 'pgsql') {
            throw new Exception("Unsupported database driver '{$config['driver']}' for connection '{$connection}'.");
        }

        if (! File::exists(storage_path('app/temp'))) {
            File::makeDirectory(storage_path('app/temp'), 0755, true);
        }

        $fileName = $connection.'_dump_'.date('Y_m_d_His').'.sql';
        $path = storage_path('app/temp/'.$fileName);

        if (app()->environment('local') && strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            // Execute dump through Docker for local Windows environment
            $user = escapeshellarg($config['username']);
            $db = escapeshellarg($config['database']);
            $escapedPath = escapeshellarg($path);

            $command = "docker exec postgres_vector_db pg_dump -U {$user} -F p {$db} > {$escapedPath}";
            exec($command);
        } else {
            // Production standard secure dump
            PostgreSql::create()
                ->setDbName($config['database'])
                ->setUserName($config['username'])
                ->setPassword($config['password'] ?? '')
                ->setHost($config['host'] ?? '127.0.0.1')
                ->setPort($config['port'] ?? 5432)
                ->dumpToFile($path);
        }

        return $path;
    }

    private function restoreDatabase(string $connection, string $filePath): void
    {
        $config = Config::get("database.connections.{$connection}");
        if (! $config) {
            throw new Exception("Database connection '{$connection}' not found.");
        }

        if ($config['driver'] !== 'pgsql') {
            throw new Exception("Unsupported database driver '{$config['driver']}' for restore.");
        }

        $host = $config['host'] ?? '127.0.0.1';
        $port = $config['port'] ?? 5432;
        $db = $config['database'];
        $user = escapeshellarg($config['username']);
        $password = $config['password'] ?? '';
        $escapedFilePath = escapeshellarg($filePath);

        $output = [];
        $returnVar = 0;

        if (app()->environment('local') && strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            // Execute restore through Docker for local Windows environment
            $command = "docker exec -i postgres_vector_db psql -U {$user} -d {$db} < {$escapedFilePath}";
            exec($command.' 2>&1', $output, $returnVar);
        } else {
            // Production standard secure restore
            putenv("PGPASSWORD={$password}");
            $command = "psql -h {$host} -p {$port} -U {$user} -d {$db} -f {$escapedFilePath}";
            exec($command.' 2>&1', $output, $returnVar);
            putenv('PGPASSWORD');
        }

        if ($returnVar !== 0) {
            throw new Exception('Restore command failed. Output: '.implode("\n", $output));
        }
    }
}
