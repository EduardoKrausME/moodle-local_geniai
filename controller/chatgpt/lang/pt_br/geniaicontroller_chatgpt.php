<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * geniaicontroller_chatgpt.php
 *
 * @package   geniaicontroller_chatgpt
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die;

$string['pluginname'] = 'ChatGPT / OpenAI';
$string['privacy:metadata:openai'] = 'Mensagens e instruções contextuais são enviadas à API Responses da OpenAI. Elas podem conter informações pessoais fornecidas pelo usuário. O controlador envia a requisição com o armazenamento desativado; o processamento e a retenção remotos seguem as regras do serviço e a configuração da conta.';
$string['privacy:metadata:openai:input'] = 'Mensagens fornecidas pelo usuário, mensagens anteriores da conversa e instruções contextuais, como o conteúdo do curso e o idioma do usuário.';
$string['privacy:metadata:openai:model'] = 'Modelo de IA selecionado para a requisição.';
$string['settings_desc'] = 'Configurações de conexão e geração do controlador OpenAI.';
