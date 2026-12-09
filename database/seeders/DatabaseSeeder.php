<?php

namespace Database\Seeders;

use App\Enums\SettingType;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Setting;
use App\Repositories\UserRepository;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(UserRepository $users): void
    {
        $categories = [
            ['code' => 'LIC', 'name' => 'Software License', 'description' => 'Lisensi perangkat lunak'],
            ['code' => 'DOM', 'name' => 'Domain', 'description' => 'Registrasi & perpanjangan domain'],
            ['code' => 'SSL', 'name' => 'SSL Certificate', 'description' => 'Sertifikat SSL untuk domain perusahaan'],
            ['code' => 'WEB', 'name' => 'Web Hosting', 'description' => 'Web Hosting'],
            ['code' => 'PWEB', 'name' => 'Premium Web Hosting', 'description' => 'Premium Web Hosting'],
            ['code' => 'WAR', 'name' => 'Hardware Warranty', 'description' => 'Garansi perangkat keras'],
            ['code' => 'MNT', 'name' => 'Maintenance', 'description' => 'Kontrak pemeliharaan'],
        ];
        foreach ($categories as $category) {
            Category::updateOrCreate(['code' => $category['code']], $category);
        }

        // firstOrCreate: nilai yang sudah diubah Admin tidak ditimpa saat seeder dijalankan ulang.
        $settings = [
            ['key' => 'reminder.check_time', 'value' => '09:00', 'type' => SettingType::Time],
            ['key' => 'reminder.overdue_interval_days', 'value' => '1', 'type' => SettingType::Int],
            ['key' => 'whatsapp.enabled', 'value' => '1', 'type' => SettingType::Bool],
        ];
        foreach ($settings as $setting) {
            Setting::firstOrCreate(['key' => $setting['key']], $setting);
        }

        // $password = config('itrem.seed_admin_password');
        // if (blank($password)) {
        //     if (! app()->environment('local', 'testing')) {
        //         throw new RuntimeException('Isi SEED_ADMIN_PASSWORD di .env sebelum seeding di luar local.');
        //     }
        //     $password = 'password';
        // }

        // foreach ([
        //     ['admin@itrem.test', 'Admin', UserRole::Admin],
        //     ['dendy@itrem.test', 'Dendy', UserRole::Staff],
        //     ['mahbub@itrem.test', 'Mahbub', UserRole::Staff],
        //     ['kristanto@itrem.test', 'Kristanto', UserRole::Manager],
        // ] as [$email, $name, $role]) {
        //     $users->firstOrCreateByEmail($email, ['name' => $name, 'password' => $password, 'role' => $role]);
        // }
    }
}
