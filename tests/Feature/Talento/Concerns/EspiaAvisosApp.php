<?php

namespace Tests\Feature\Talento\Concerns;

use App\Services\Core\FcmV1Service;

/** Sustituye el enviador FCM por uno que solo anota: ninguna prueba llama a Google. */
trait EspiaAvisosApp
{
    private function espiarAvisos(): FcmV1Service
    {
        $espia = new class extends FcmV1Service {
            public array $enviados = [];

            public function configurado(): bool
            {
                return true;
            }

            public function enviar(array $tokens, string $titulo, string $cuerpo, array $data = []): array
            {
                foreach ($tokens as $token) {
                    $this->enviados[] = compact('token', 'titulo', 'cuerpo');
                }

                return ['sent' => count($tokens), 'failed' => 0, 'invalidos' => [], 'error' => null];
            }

            public function salio(string $token, ?string $titulo = null, ?string $parteDelCuerpo = null): bool
            {
                return collect($this->enviados)->contains(fn ($a) => $a['token'] === $token
                    && ($titulo === null || $a['titulo'] === $titulo)
                    && ($parteDelCuerpo === null || str_contains($a['cuerpo'], $parteDelCuerpo)));
            }
        };
        $this->app->instance(FcmV1Service::class, $espia);

        return $espia;
    }
}
