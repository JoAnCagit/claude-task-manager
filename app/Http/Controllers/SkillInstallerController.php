<?php

namespace App\Http\Controllers;

use App\Services\ClaudeSkills;
use Illuminate\Http\Response;

/**
 * Instalador de las skills de Claude Code para este servidor. Es público porque no lleva ningún secreto:
 * el token personal lo pide el propio script y lo comprueba contra la API.
 */
class SkillInstallerController extends Controller
{
    public const ROUTE = 'claude.installer';

    public function __invoke(ClaudeSkills $skills): Response
    {
        return response($skills->installer(url('/')), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
