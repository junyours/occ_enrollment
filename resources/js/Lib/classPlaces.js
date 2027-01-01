// How many places a class has left, where staff pick classes for a student. Its limit is the one of
// its section. A full class can still be added, but the page asks first (App\Services\EnrollmentCheck).
import { sameSubject } from './sameSubject.js';
import { readClass } from './studentNeeds.js';
import { placesText } from './subjectsToRetake.js';

const placesOf = ({ max_students, student_count }) => max_students - student_count;

// A section without a limit never fills up.
export const isFull = (item) => item.max_students > 0 && placesOf(item) <= 0;

/** "2 places left", "Full" or "6 over the limit". */
export const placesNote = (item) => (placesOf(item) < 0 ? `${-placesOf(item)} over the limit` : placesText(placesOf(item)));

/** The other classes of the search that have places and fit beside the subjects on the page. */
export const othersWithPlaces = (item, found, subjects) => found
    .filter((other) => other.id !== item.id && sameSubject(other, item))
    .map((other) => readClass(other, subjects.filter((subject) => !subject.isPendingRemoval)))
    .filter(({ fits }) => fits);

/** The classes that the page showed as full, for the server to tell which ones filled up since. Null when it couldn't check. */
export const shownFull = (check) => check.result && check.result.classes
    .filter(({ issues }) => issues.some(({ type }) => type === 'full'))
    .map(({ class_id }) => class_id);
