<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;
use App\Models\User;

class AuthServiceProvider extends ServiceProvider
{
    protected $policies = [
        \App\Models\Banner::class        => \App\Policies\BannerPolicy::class,
        \App\Models\SocialAccount::class => \App\Policies\SocialAccountPolicy::class,
        \App\Models\ScheduledPost::class => \App\Policies\ScheduledPostPolicy::class,
    ];

    public function boot()
    {
        $this->registerPolicies();

        // Token de API: não vale para membro suspenso nem para Colaborador de ONG
        // (o colaborador não tem acesso ao financeiro, que é o que a API expõe).
        \Laravel\Sanctum\Sanctum::authenticateAccessTokensUsing(function ($token, bool $isValid) {
            $u = $token->tokenable;
            if (!$isValid || !$u) {
                return false;
            }
            if (($u->status ?? null) === 'suspended') {
                return false;
            }
            return !($u->role === 'employee' && optional($u->tenant)->type === 'ngo');
        });

        // super_admin passa nos gates de módulo, mas nunca sobre um registro de
        // outra organização: os dados das organizações são delas (auditoria
        // 12/12/2026). Com um model de outro tenant nos argumentos, nega.
        Gate::before(function (User $user, string $ability, array $arguments = []) {
            if ($user->role !== 'super_admin') return null;
            foreach ($arguments as $arg) {
                if ($arg instanceof \Illuminate\Database\Eloquent\Model
                    && array_key_exists('tenant_id', $arg->getAttributes())
                    && $arg->getAttribute('tenant_id') !== null
                    && (int) $arg->getAttribute('tenant_id') !== (int) $user->tenant_id) {
                    return false;
                }
            }
            return true;
        });

        // ── Gates de módulo ───────────────────────────────────────────────────
        // Verifica spatie permissions (quando seeder rodou) com fallback para
        // coluna role. O try/catch absorve PermissionDoesNotExist em ambientes
        // de teste onde o seeder ainda não rodou.

        // Coordenação (role manager) dentro de uma ONG opera captação, financeiro e gestão.
        $ngoCoordinator = fn (User $user): bool => $user->role === 'manager' && optional($user->tenant)->type === 'ngo';

        $perm = function (User $user, string $permission): bool {
            try {
                return $user->hasPermissionTo($permission);
            } catch (\Throwable) {
                return false;
            }
        };

        Gate::define('access-whatsapp', function (User $user) use ($perm) {
            return $perm($user, 'access-whatsapp') || in_array($user->role, ['manager', 'ngo', 'common', 'client']);
        });

        // Bloco 3 — Gate específico pra WhatsApp Cloud API (per-plano).
        // Fica separado de access-whatsapp: quem NÃO tem esse gate ainda pode
        // usar Evolution API (legado, gratuito). O gate combina role + plano.
        Gate::define('has-whatsapp-cloud', function (User $user) {
            if (!in_array($user->role, ['manager', 'ngo', 'common', 'client'], true)) {
                return false;
            }
            return $user->tenant?->hasCapability('whatsapp_cloud') ?? true;
        });

        Gate::define('access-manager', function (User $user) use ($perm) {
            return $perm($user, 'access-manager') || in_array($user->role, ['manager', 'ngo', 'common', 'client']);
        });

        Gate::define('access-admin', function (User $user) {
            return $user->role === 'super_admin';
        });

        Gate::define('access-social-ai', function (User $user) use ($perm) {
            return $perm($user, 'access-social-ai') || in_array($user->role, ['manager', 'ngo', 'common', 'client']);
        });

        // Posts automáticos da organização: gestor (ngo) e coordenação (manager); colaborador não.
        Gate::define('access-social-auto', function (User $user) use ($perm) {
            return $perm($user, 'access-social-auto') || in_array($user->role, ['ngo', 'manager', 'common', 'client'], true);
        });

        Gate::define('manage-settings', function (User $user) use ($perm) {
            return $perm($user, 'manage-settings') || $user->role === 'super_admin';
        });

        Gate::define('manage-donors', function (User $user) use ($perm, $ngoCoordinator) {
            return $perm($user, 'manage-donors') || in_array($user->role, ['ngo', 'super_admin']) || $ngoCoordinator($user);
        });

        Gate::define('manage-grants', function (User $user) use ($perm, $ngoCoordinator) {
            return $perm($user, 'manage-grants') || in_array($user->role, ['ngo', 'super_admin']) || $ngoCoordinator($user);
        });

        Gate::define('manage-projects', function (User $user) use ($perm) {
            return $perm($user, 'manage-projects') || in_array($user->role, ['manager', 'super_admin', 'common']);
        });

        Gate::define('manage-broadcast', function (User $user) use ($perm) {
            return $perm($user, 'manage-broadcast') || in_array($user->role, ['manager', 'ngo', 'super_admin', 'client']);
        });

        // Deletar beneficiario (individual ou bulk) e restrito ao administrador
        // da conta — employee opera o modulo (CRUD, atendimentos, exports) mas
        // nao remove cadastros. Decisao do dono em 2026-07-31.
        Gate::define('delete-beneficiaries', function (User $user) use ($perm) {
            return $perm($user, 'delete-beneficiaries') || in_array($user->role, ['ngo', 'manager', 'common', 'client']);
        });

        // Gerenciar equipe (criar/editar/remover usuarios do tenant e definir
        // role deles) — restrito ao administrador da conta pra fechar bypass
        // de privilege escalation (auditoria 2026-08-29, achado critico #1).
        Gate::define('manage-team', function (User $user) use ($perm) {
            return $perm($user, 'manage-team') || $user->role === 'ngo';
        });

        // RH da OSC — folha, funcionarios com CPF/PIS/salario, voluntarios,
        // certificados. Auditoria 2026-08-29 achado #2 (alta).
        Gate::define('manage-hr', function (User $user) use ($perm) {
            return $perm($user, 'manage-hr') || $user->role === 'ngo';
        });

        // Portal publico de Transparencia (conselho, docs, parcerias). Afeta
        // pagina externa. Auditoria 2026-08-29 achado #3 (alta).
        Gate::define('manage-transparency', function (User $user) use ($perm) {
            return $perm($user, 'manage-transparency') || $user->role === 'ngo';
        });

        // SIC — Servico de Informacao ao Cidadao (LAI). Responder e mudar
        // status de chamado oficial. Auditoria 2026-08-29 achado #4 (alta).
        Gate::define('manage-sic', function (User $user) use ($perm) {
            return $perm($user, 'manage-sic') || $user->role === 'ngo';
        });

        // ── Gates P2 (media severidade) — auditoria 2026-08-29 ────────────────
        // Padrao: apenas 'ngo' (admin do tenant NGO); super_admin passa via
        // Gate::before. Widen pra 'manager' se area operacional exigir.

        Gate::define('manage-contracts', function (User $user) use ($perm, $ngoCoordinator) {
            return $perm($user, 'manage-contracts') || in_array($user->role, ['ngo', 'common'], true) || $ngoCoordinator($user);
        });

        // Compartilhado por AssetController + InventoryController (patrimonio
        // e almoxarifado sao gestao patrimonial da OSC).
        Gate::define('manage-assets', function (User $user) use ($perm, $ngoCoordinator) {
            return $perm($user, 'manage-assets') || $user->role === 'ngo' || $ngoCoordinator($user);
        });

        Gate::define('manage-campaigns', function (User $user) use ($perm, $ngoCoordinator) {
            return $perm($user, 'manage-campaigns') || $user->role === 'ngo' || $ngoCoordinator($user);
        });

        Gate::define('manage-budget', function (User $user) use ($perm, $ngoCoordinator) {
            return $perm($user, 'manage-budget') || $user->role === 'ngo' || $ngoCoordinator($user);
        });

        Gate::define('manage-receipts', function (User $user) use ($perm, $ngoCoordinator) {
            return $perm($user, 'manage-receipts') || $user->role === 'ngo' || $ngoCoordinator($user);
        });

        // Prefix /personal/* — painel MEI/autonomo/PJ. So role=common (dono
        // do tenant common) e super_admin devem acessar. Fecha vetor onde
        // user role=ngo/manager/employee do mesmo tenant acessava clientes
        // MEI e recibos NFS-e. Auditoria 2026-08-29 P3.a.
        Gate::define('access-personal', function (User $user) use ($perm) {
            return $perm($user, 'access-personal') || $user->role === 'common';
        });

        // Landing page custom domain (add-on pago). Cliente so acessa se o
        // super_admin ativou tenants.custom_domain_addon_active. Alem disso,
        // exige role ngo (dono da OSC/tenant) — outros papeis nao configuram.
        Gate::define('use-custom-domain', function (User $user) {
            if ($user->role !== 'ngo') {
                return false;
            }
            return (bool) ($user->tenant?->custom_domain_addon_active ?? false);
        });
    }
}
