// Remembered per list: a teacher may sign in on the tab a student just signed out of.
const started = new Set();

/**
 * Other pages are fetched ahead, so they open at once. That starts only when someone is signed in:
 * the sign-in page shouldn't use up a phone's mobile data.
 *
 * A student gets the pages students open (App\Support\StudentPageFiles). Everyone else gets the
 * whole website, about 5 MB: AppServiceProvider's Vite::prefetch waits for this "signed-in" event.
 */
export function fetchAhead(page) {
    const user = page.props.auth?.user;
    if (!user) return;

    const list = user.user_role === "student" ? "student pages" : "whole website";
    if (started.has(list)) return;
    started.add(list);

    const start = () => {
        if (list === "student pages") fetchFiles(window.studentPageFiles ?? []);
        else window.dispatchEvent(new Event("signed-in"));
    };

    // The page itself comes first.
    if (document.readyState === "complete") start();
    else window.addEventListener("load", start, { once: true });
}

// Three at a time, as Vite::prefetch does, so a tap on another page doesn't have to wait for them.
function fetchFiles(files) {
    const waiting = [...files];

    const next = () => {
        const href = waiting.shift();
        if (!href) return;

        const link = document.createElement("link");
        Object.assign(link, { rel: "prefetch", href, onload: next, onerror: next });
        document.head.append(link);
    };

    for (let i = 0; i < 3; i++) next();
}
