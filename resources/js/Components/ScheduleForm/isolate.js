// What stays within reach: messages must still be read out and clicked, and the guide used.
const KEPT = '[aria-live], [role="region"], [data-guide-card]';

/**
 * Leaves only these elements, which are next to each other, for the mouse, the Tab key
 * and screen readers, by making the rest of the page inert. Gives back what undoes it.
 */
export function isolate(elements) {
    const rest = [];

    for (let kept = elements; kept[0].parentElement && kept[0] !== document.body; kept = [kept[0].parentElement]) {
        rest.push(...[...kept[0].parentElement.children].filter((other) => !kept.includes(other) && !other.inert && !other.matches(KEPT)));
    }
    rest.forEach((element) => { element.inert = true; });

    return () => rest.forEach((element) => { element.inert = false; });
}
