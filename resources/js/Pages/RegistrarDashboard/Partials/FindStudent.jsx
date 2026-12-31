import { useState } from "react";
import { router } from "@inertiajs/react";
import { Search } from "lucide-react";
import { cn } from "@/Lib/Utils";
import { Input } from "@/Components/ui/input";

/** Opens the Student List with the search already done. */
export function FindStudent({ className }) {
    const [search, setSearch] = useState("");

    function find(event) {
        event.preventDefault();
        if (search.trim()) router.get(route("student-list"), { search: search.trim() });
    }

    return (
        <form role="search" onSubmit={find} className={cn("relative", className)}>
            <Search aria-hidden="true" className="pointer-events-none absolute left-3.5 top-1/2 size-[18px] -translate-y-1/2 text-muted-foreground" />
            <Input
                type="search"
                enterKeyHint="search"
                value={search}
                onChange={(event) => setSearch(event.target.value)}
                placeholder="Find a student by name or ID number"
                aria-label="Find a student by name or ID number"
                className="h-[42px] rounded-xl bg-card pl-11"
            />
        </form>
    );
}
