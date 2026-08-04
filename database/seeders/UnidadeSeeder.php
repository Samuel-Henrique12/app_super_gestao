<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Unidade;

class UnidadeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $unidades = [
            ['unidade' => 'UN', 'descricao' => 'Unidade'],
            ['unidade' => 'CX', 'descricao' => 'Caixa'],
            ['unidade' => 'PC', 'descricao' => 'Pacote'],
            ['unidade' => 'FD', 'descricao' => 'Fardo'],
            ['unidade' => 'KG', 'descricao' => 'Quilograma'],
            ['unidade' => 'G', 'descricao' => 'Grama'],
            ['unidade' => 'L', 'descricao' => 'Litro'],
            ['unidade' => 'ML', 'descricao' => 'Mililitro'],
            ['unidade' => 'M', 'descricao' => 'Metro'],
            ['unidade' => 'M2', 'descricao' => 'Metro Quadrado'],
        ];

        // Idempotente: Pode Ser Reexecutado Sem Duplicar
        foreach ($unidades as $unidade) {
            Unidade::updateOrCreate(
                ['unidade' => $unidade['unidade']],
                ['descricao' => $unidade['descricao']]
            );
        }
    }
}
