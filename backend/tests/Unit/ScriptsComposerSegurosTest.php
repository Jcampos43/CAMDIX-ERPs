<?php

namespace Tests\Unit;

use Tests\TestCase;

class ScriptsComposerSegurosTest extends TestCase
{
    public function test_los_ciclos_de_composer_no_ejecutan_migraciones(): void
    {
        $composer = json_decode(file_get_contents(base_path('composer.json')), true, 512, JSON_THROW_ON_ERROR);
        $comandos = [];

        foreach ($composer['scripts'] as $valor) {
            $comandos = array_merge($comandos, is_array($valor) ? $valor : [$valor]);
        }

        $this->assertDoesNotMatchRegularExpression(
            '/(?i)\bartisan\s+(?:migrate(?:\s|$)|migrate:(?:fresh|refresh|reset|rollback)\b|db:wipe\b)/',
            implode("\n", $comandos),
        );
    }

    public function test_setup_local_no_modifica_secretos_y_prepara_ambos_lockfiles(): void
    {
        $composer = json_decode(file_get_contents(base_path('composer.json')), true, 512, JSON_THROW_ON_ERROR);
        $setup = implode("\n", $composer['scripts']['setup']);

        $this->assertDoesNotMatchRegularExpression('/(?i)artisan\s+key:generate|\.env/', $setup);
        $this->assertDoesNotMatchRegularExpression('/(?i)(?:^|\s)npm\s+install(?:\s|$)/', $setup);
        $this->assertStringContainsString('npm ci', $setup);
        $this->assertStringContainsString('npm --prefix ../frontend ci', $setup);
        $this->assertStringContainsString('npm run build -- --emptyOutDir false', $setup);
        $this->assertStringContainsString('npm --prefix ../frontend run build -- --emptyOutDir false', $setup);
        $this->assertFileExists(base_path('package-lock.json'));
        $this->assertFileExists(base_path('../frontend/package-lock.json'));
    }

    public function test_dev_inicia_el_frontend_react_en_su_directorio(): void
    {
        $composer = json_decode(file_get_contents(base_path('composer.json')), true, 512, JSON_THROW_ON_ERROR);
        $desarrollo = implode("\n", $composer['scripts']['dev']);
        $lanzador = file_get_contents(base_path('../scripts/iniciar-desarrollo.ps1'));

        $this->assertStringContainsString('iniciar-desarrollo.ps1', $desarrollo);
        $this->assertStringContainsString('D:\\tools\\php83\\php.exe', $lanzador);
        $this->assertStringContainsString('8.3.37', $lanzador);
        $this->assertStringContainsString('$env:Path = "$phpDirectory', $lanzador);
        $this->assertStringContainsString('npm run dev', $lanzador);
        $this->assertStringContainsString('npm --prefix ../frontend run dev', $lanzador);
    }

    public function test_auditoria_de_dependencias_cubre_los_dos_lockfiles_npm_y_usa_php_oficial_para_composer(): void
    {
        $auditoria = file_get_contents(base_path('../scripts/auditar-dependencias.ps1'));

        $this->assertStringContainsString("Join-Path \$backendRoot 'package-lock.json'", $auditoria);
        $this->assertStringContainsString("Join-Path \$frontendRoot 'package-lock.json'", $auditoria);
        $this->assertStringContainsString("'Composer audit (dependencias bloqueadas)' \$phpExecutable @(\$composerPhar, 'audit'", $auditoria);
        $this->assertStringContainsString("'NPM audit (lockfile de backend)' \$npm", $auditoria);
        $this->assertStringContainsString("'NPM audit (dependencias de runtime y desarrollo)' \$npm", $auditoria);
    }

    public function test_ci_audita_los_lockfiles_npm_de_backend_y_frontend(): void
    {
        $workflow = file_get_contents(base_path('../.github/workflows/ci.yml'));

        $this->assertMatchesRegularExpression(
            '/name: Audit NPM dependencies\s+working-directory: frontend\s+run: npm audit --audit-level=low/',
            $workflow,
        );
        $this->assertMatchesRegularExpression(
            '/name: Audit backend NPM dependencies\s+working-directory: backend\s+run: npm audit --audit-level=low/',
            $workflow,
        );
    }
}
