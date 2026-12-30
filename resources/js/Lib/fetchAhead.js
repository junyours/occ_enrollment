let started = false;

/**
 * The website's other pages are fetched ahead, so they open at once. That is about 5 MB, so it
 * starts only when someone is signed in: the sign-in page shouldn't use up a phone's mobile data.
 * AppServiceProvider's Vite::prefetch waits for this "signed-in" event.
 */
export function fetchAhead(page) {
    if (started || !page.props.auth?.user) return;
    started = true;

    const start = () => window.dispatchEvent(new Event("signed-in"));

    // The page itself comes first.
    if (document.readyState === "complete") start();
    else window.addEventListener("load", start, { once: true });
}
