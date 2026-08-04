<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\User;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Usuario Publico de Demonstracao
        User::updateOrCreate(
            ['email' => 'demo@supergestao.com'],
            [
                'name' => 'Visitante Demo',
                'password' => 'demo1234'
            ]
        );
    }
}
