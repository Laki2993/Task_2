<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class CommitMessageCommand extends Command
{
    protected $signature = 'commit:ai {--type=} {--scope=} {--dry-run}';
    protected $description = 'Generate commit message via GitHub Models (GPT-4.1)';

    public function handle()
    {
        $diff = shell_exec('git diff --cached 2>&1');
        
        if (!$diff || !trim($diff)) {
            $this->error('No staged changes. Run: git add .');
            return 1;
        }

        if ($this->option('dry-run')) {
            $this->info('DRY RUN mode');
            $this->line("Diff: " . substr($diff, 0, 200) . "...");
            return 0;
        }

        $token = env('GITHUB_TOKEN');
        
        if (!$token) {
            $this->error('GITHUB_TOKEN not found in .env');
            $this->line('Add: GITHUB_TOKEN=github_pat_... to .env file');
            return 1;
        }

        $prompt = $this->buildPrompt($diff);
    
        $this->info('Generating with GPT-4.1 via GitHub Models...');

        $response = Http::withoutVerifying()
            ->withHeaders([
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json',
            ])->post('https://models.inference.ai.azure.com/chat/completions', [
                'model' => 'gpt-4.1-nano',
                'messages' => [
                    ['role' => 'user', 'content' => $prompt]
                ],
                'temperature' => 0.5,
                'max_tokens' => 100
            ]);

        if (!$response->successful()) {
            $this->error('API Error: ' . $response->body());
            return 1;
        }

        $message = $response->json()['choices'][0]['message']['content'] ?? 'chore: update';
        $message = trim($message, "\"'\n\r ");

        $this->info('Generated commit message:');
        $this->line($message);

        if ($this->confirm('Make commit with this message?')) {
            $escaped = str_replace('"', '\\"', $message);
            shell_exec("git commit -m \"{$escaped}\"");
            $this->info('Commit created!');
        }
        
        return 0;
    }

    private function buildPrompt($diff)
    {
        $type = $this->option('type') ?: 'auto';
        $scope = $this->option('scope') ? "({$this->option('scope')})" : '';

        return "Analyze git diff. Return ONLY ONE conventional commit line.

Format: {$type}{$scope}: short description (English, present tense, max 72 chars)

Examples:
- feat(auth): add login validation
- fix(api): handle null response
- docs: update readme

Diff:
" . substr($diff, 0, 4000) . "

Return just the commit line, nothing else.";
    }
}