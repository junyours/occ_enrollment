import { useState } from 'react';

/**
 * The classes that a student will be enrolled in: the section's own (or what an enrolled student
 * has now), without those that were taken out, and the ones added from other sections.
 */
export function useEnrollList(own) {
    const [out, setOut] = useState([]); // { id, why } of its own classes
    const [all, setAdded] = useState([]);
    const added = all.filter(({ id }) => !own.some((item) => item.id === id)); // just saved: already in its own
    const outOf = (item) => out.find(({ id }) => id === item.id);

    return {
        classes: [...own.filter((item) => !outOf(item)), ...added],
        takenOut: own.filter(outOf).map((item) => ({ ...item, why: outOf(item).why })),
        changed: out.length > 0 || added.length > 0,
        add: (item) => (own.some(({ id }) => id === item.id)
            ? setOut((before) => before.filter(({ id }) => id !== item.id))
            : setAdded((before) => [...before, { ...item, isAdded: true, isPendingAdd: true }])),
        takeOut: (items) => {
            const ids = items.map(({ item }) => item.id);
            setAdded((before) => before.filter(({ id }) => !ids.includes(id)));
            setOut((before) => [...before, ...items.filter(({ item }) => !item.isAdded).map(({ item, why }) => ({ id: item.id, why }))]);
        },
        reset: () => { setOut([]); setAdded([]); },
    };
}
