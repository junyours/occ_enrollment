import { createContext, useContext, useEffect, useState } from "react";

// The colour themes (app.css), for light and dark mode alike: dark mode is
// the .dark class with the colour's class beside it (Default has none).
export const COLOR_THEMES = ["light", "blue", "yellow", "maroon"];
const ALL_THEMES = [...COLOR_THEMES, "dark"];

// How each looks, for pickers: its page and button colours (app.css), since
// only the current theme's colours are on the page.
export const THEME_LOOKS = {
    light: { name: "Default", page: "hsl(0 0% 98%)", accent: "hsl(221.2 83.2% 53.3%)" },
    blue: { name: "Blue", page: "hsl(220 33% 98%)", accent: "hsl(221.2 75% 45%)" },
    yellow: { name: "Yellow", page: "hsl(45 30% 98%)", accent: "hsl(45 95% 52%)" },
    maroon: { name: "Maroon", page: "hsl(347 10% 97%)", accent: "hsl(347 70% 22%)" },
};

// Dark mode's page, and each colour's button colour in it (app.css, .dark.<colour>).
export const DARK_LOOK = { page: "hsl(240 10% 3.9%)" };
export const DARK_ACCENTS = {
    light: "hsl(217.2 91.2% 59.8%)",
    blue: "hsl(221 83% 65%)",
    yellow: "hsl(46 90% 55%)",
    maroon: "hsl(347 65% 38%)",
};

const ThemeProviderContext = createContext({
    theme: "light",
    setTheme: () => null,
    color: "light",
    setColor: () => null,
    dark: false,
    setDark: () => null,
});

function read(key) {
    try {
        return localStorage.getItem(key);
    } catch {
        return null;
    }
}

function save(key, value) {
    try {
        localStorage.setItem(key, value);
    } catch {
        // Can't save: it lasts until the page is closed.
    }
}

/**
 * The theme: dark mode on or off, and the colour theme, used in both.
 * `theme` is "dark" or the colour, saved under storageKey as before; the
 * colour is saved apart (`${storageKey}-color`) so it's kept in dark mode.
 */
export function ThemeProvider({
    children,
    defaultTheme = "light",
    storageKey = "theme",
    ...props
}) {
    const colorKey = `${storageKey}-color`;
    const [dark, setDarkState] = useState(() => read(storageKey) === "dark");
    const [color, setColorState] = useState(() => {
        const saved = read(storageKey);
        if (COLOR_THEMES.includes(saved)) return saved;
        const savedColor = read(colorKey);
        return COLOR_THEMES.includes(savedColor) ? savedColor : defaultTheme;
    });
    const theme = dark ? "dark" : color;

    useEffect(() => {
        const root = window.document.documentElement;
        root.classList.remove(...ALL_THEMES);
        if (dark) {
            root.classList.add("dark");
            if (color !== "light") root.classList.add(color);
        } else {
            root.classList.add(color);
        }
    }, [dark, color]);

    const setDark = (value) => {
        setDarkState(value);
        save(storageKey, value ? "dark" : color);
    };

    const setColor = (value) => {
        if (!COLOR_THEMES.includes(value)) return;
        setColorState(value);
        save(colorKey, value);
        if (!dark) save(storageKey, value);
    };

    const value = {
        theme,
        color,
        dark,
        setDark,
        setColor,
        // As before: "dark" turns dark mode on, a colour turns it off and uses that colour.
        setTheme: (newTheme) => {
            if (newTheme === "dark") return setDark(true);
            if (!COLOR_THEMES.includes(newTheme)) return;
            setColorState(newTheme);
            setDarkState(false);
            save(colorKey, newTheme);
            save(storageKey, newTheme);
        },
    };

    return (
        <ThemeProviderContext.Provider value={value} {...props}>
            {children}
        </ThemeProviderContext.Provider>
    );
}

export const useTheme = () => {
    const context = useContext(ThemeProviderContext);

    if (!context) {
        throw new Error("useTheme must be used within a ThemeProvider");
    }

    return context;
};
