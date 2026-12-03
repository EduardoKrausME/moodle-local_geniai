// This file is part of Moodle - https://moodle.org/
// GPL v3 or later. See https://www.gnu.org/licenses/.
/**
 * Panda Tutor course chat using the authenticated Moodle AJAX service.
 *
 * @module local_geniai/panda_tutor
 * @copyright 2026 Eduardo Kraus
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(["jquery", "core/ajax"], function ($, Ajax) {
    "use strict";
    return {
        init: function (courseid) {
            const root = document.getElementById("local-geniai-panda-tutor");
            if (!root) {
                return;
            }
            const form = root.querySelector('[data-region="question"]');
            if (!form) {
                return;
            }
            const input = form.querySelector("textarea");
            const button = form.querySelector("button");
            const status = root.querySelector('[data-region="status"]');
            const messages = root.querySelector('[data-region="messages"]');
            form.addEventListener("submit", function (event) {
                event.preventDefault();
                const question = input.value.trim();
                if (button.disabled || question.length < 5 || question.length > 500) {
                    return;
                }
                const prompt = document.createElement("p");
                prompt.className = "font-weight-bold fw-bold";
                prompt.textContent = question;
                messages.appendChild(prompt);
                const answer = document.createElement("p");
                messages.appendChild(answer);
                input.value = "";
                button.disabled = true;
                status.textContent = status.dataset.wait;
                const finish = function (error) {
                    status.textContent = error ? status.dataset.error : "";
                    button.disabled = false;
                };
                try {
                    Ajax.call([{
                        methodname: "local_geniai_chat",
                        args: {courseid: courseid, message: question}
                    }])[0].then(function (response) {
                        answer.textContent = response.content || "";
                        finish(!response.result);
                    }, function () {
                        finish(true);
                    });
                } catch (error) {
                    finish(true);
                }
            });
        }
    };
});
