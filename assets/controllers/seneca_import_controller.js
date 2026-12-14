import { Controller } from '@hotwired/stimulus';

/**
 * Vista previa de la importación del XML de horarios de Séneca. Cada parte (tramos, cursos y grupos, dependencias) es un
 * bloque `[data-section]` con sus casillas: los botones «Todo» y «Nada» marcan o desmarcan un bloque, un contador dice
 * cuántos elementos hay marcados, la jornada elegida muestra solo sus tramos y, en los cursos, marcar un curso marca todos
 * sus grupos y marcar un grupo marca también su curso. El servidor valida lo mismo: esto solo facilita elegir.
 */
export default class extends Controller {
    static targets = ['shiftPanel', 'count'];

    connect() {
        this.showShift();
        this.refresh();
    }

    shift() {
        this.showShift();
        this.refresh();
    }

    showShift() {
        const chosen = this.element.querySelector('input[name="shift"]:checked');
        this.shiftPanelTargets.forEach((panel) => {
            const active = chosen !== null && panel.dataset.shift === chosen.value;
            panel.hidden = !active;
            panel.querySelectorAll('input').forEach((input) => { input.disabled = !active; });
        });
    }

    all(event) {
        this.setSection(event.params.section, true);
    }

    none(event) {
        this.setSection(event.params.section, false);
    }

    setSection(section, checked) {
        this.element.querySelectorAll(`[data-section="${section}"] input[type="checkbox"]:not(:disabled)`)
            .forEach((input) => { input.checked = checked; });
        this.refresh();
    }

    courseToggled(event) {
        const course = event.currentTarget.dataset.course;
        this.element.querySelectorAll(`input[data-kind="group"][data-course="${course}"]`)
            .forEach((group) => { group.checked = event.currentTarget.checked; });
        this.refresh();
    }

    groupToggled(event) {
        if (event.currentTarget.checked) {
            const course = this.element.querySelector(`input[data-kind="course"][data-course="${event.currentTarget.dataset.course}"]`);
            if (course) {
                course.checked = true;
            }
        }
        this.refresh();
    }

    /** Cuenta lo marcado de cada parte (en los cursos, los grupos: es lo que se crea). */
    refresh() {
        this.countTargets.forEach((target) => {
            const section = target.dataset.section;
            const selector = section === 'courses'
                ? `[data-section="${section}"] input[data-kind="group"]:checked`
                : `[data-section="${section}"] input[type="checkbox"]:checked:not(:disabled)`;
            const count = this.element.querySelectorAll(selector).length;
            target.textContent = target.dataset.template.replace('%count%', String(count));
        });
    }
}
