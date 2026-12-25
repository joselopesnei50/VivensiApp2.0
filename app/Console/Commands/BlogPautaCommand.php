<?php

namespace App\Console\Commands;

use App\Services\Blog\BlogAutoConfig;
use App\Services\Blog\BlogPautaPlanner;
use Illuminate\Console\Command;

/**
 * Pauta do blog. Sem opções (1x por dia): sugere temas para as datas livres
 * e manda escrever os temas aprovados que estão chegando.
 * --publicar (a cada 15 min): publica os textos aprovados cuja data chegou.
 */
class BlogPautaCommand extends Command
{
    protected $signature = 'blog:pauta {--publicar : Só publica os textos aprovados cuja data chegou}';

    protected $description = 'Pauta do blog: sugere temas, escreve os aprovados e publica os textos aprovados na data.';

    public function handle(BlogPautaPlanner $planner): int
    {
        $planner->syncWithPosts();
        $stuck = $planner->unstick();
        if ($stuck) {
            $this->warn("{$stuck} escrita(s) travada(s) marcada(s) como erro.");
        }

        $published = $planner->publishDue();
        $this->info("Publicados: {$published}");
        if ($this->option('publicar')) {
            return self::SUCCESS;
        }

        $cfg = BlogAutoConfig::get();
        if (empty($cfg['enabled'])) {
            $this->line('Pauta automática desligada: nada a sugerir ou escrever.');

            return self::SUCCESS;
        }

        try {
            $this->info('Temas sugeridos: '.$planner->suggest(null, $cfg));
        } catch (\Throwable $e) {
            $this->error('Sugestão de pauta falhou: '.$e->getMessage());
        }
        $this->info('Textos mandados escrever: '.$planner->writeDue(null, $cfg));

        return self::SUCCESS;
    }
}
