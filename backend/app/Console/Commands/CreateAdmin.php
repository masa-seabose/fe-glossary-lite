<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    protected $signature = 'app:create-admin {email?} {--generate : 初回パスワードを生成して.local内に保存する}';
    protected $description = '管理者を作成する。既存ユーザーの上書きはしない';

    public function handle(): int
    {
        $email = $this->argument('email') ?: $this->ask('管理者のメールアドレス');
        if (Validator::make(['email' => $email], ['email' => 'required|email|max:255'])->fails()) {
            $this->error('有効なメールアドレスを指定してください。');
            return self::FAILURE;
        }
        if (User::where('email', $email)->exists()) {
            $this->error('このメールアドレスは登録済みです。変更しませんでした。');
            return self::FAILURE;
        }
        $password = $this->option('generate') ? Str::password(24) : $this->secret('初期パスワード（英字・数字を含む12文字以上）');
        if (Validator::make(['password' => $password], ['password' => ['required', \Illuminate\Validation\Rules\Password::min(12)->letters()->numbers()]])->fails()) {
            $this->error('パスワードの条件を満たしていません。');
            return self::FAILURE;
        }
        if ($this->option('generate')) {
            $directory = base_path('../.local');
            if (!is_dir($directory) && !mkdir($directory, 0700, true)) {
                $this->error('認証情報の保存先を作成できませんでした。');
                return self::FAILURE;
            }
            $file = $directory.'/admin-credentials.txt';
            $handle = @fopen($file, 'x');
            if (!$handle) {
                $this->error('認証情報ファイルが既に存在するか、作成できません。上書きしませんでした。');
                return self::FAILURE;
            }
            $slug = config('admin.slug');
            $url = $slug ? rtrim(config('app.url'), '/').'/'.$slug : 'GLOSSARY_ADMIN_SLUG を設定してください';
            fwrite($handle, "URL: $url\nEmail: $email\nPassword: $password\n\nログイン後にパスワードを変更し、このファイルを削除してください。\n");
            fclose($handle);
        }
        User::forceCreate(['name' => '管理者', 'email' => $email, 'password' => $password, 'is_admin' => true]);
        $this->info('管理者を作成しました。');
        if ($this->option('generate')) {
            $this->info('初期認証情報: .local/admin-credentials.txt（ログイン後にパスワードを変更してください）');
        }
        return self::SUCCESS;
    }
}
