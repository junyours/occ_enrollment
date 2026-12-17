import { usePage } from '@inertiajs/react';
import axios from 'axios';
import { useEffect, useRef } from 'react';

const PAUSE = 1000;

/**
 * Logs what the NSTP director searches in a list that is filtered in the browser, where the server
 * never sees the search. Sent once they stop typing, or leave the page.
 *
 * @param {object} list What is searched: { list: 'section-students', component, section }
 * @param {string} search The text in the search box.
 * @param {string[]} results The name of everything the search matches.
 */
export default function useLogSearch(list, search, results) {
    const isDirector = usePage().props.auth?.user?.user_role === 'nstp_director';
    const latest = useRef({});
    const waiting = useRef('');
    const logged = useRef('');

    latest.current = { ...list, total: results.length, shown: results.slice(0, 10) };

    const send = () => {
        if (!waiting.current) return;

        logged.current = waiting.current;
        waiting.current = '';
        // Never in the way of the search itself.
        axios.post(route('nstp-director.log-search'), { ...latest.current, search: logged.current }).catch(() => {});
    };

    useEffect(() => {
        const term = search.trim();
        waiting.current = '';

        if (!isDirector) return;
        if (!term) logged.current = '';
        if (term === logged.current) return;

        waiting.current = term;
        const timer = setTimeout(send, PAUSE);
        return () => clearTimeout(timer);
    }, [search, isDirector]);

    useEffect(() => send, []);
}
