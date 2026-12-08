import { createContext, useContext, useEffect, useState } from "react";

// The colour themes (app.css). Each is a light theme: dark mode has one look
// of its own and replaces whichever is chosen, which comes back when it's off.
export const COLOR_THEMES = ["light", "blue", "yellow", "maroon"];
const ALL_THEMES = [...COLOR_THEMES, "dark"];

// How each looks, for pickers: its page and button colours (app.css), since
// only the current theme's colours are on the page.
export const THEME_LOOKS = {
    light: { name: "Default", page: "hsl(0 0% 98%)", accent: "hsl(221.2 83.2% 53.3%)" },
    blue: { name: "Blue", page: "hsl(220 33% 98%)", accent: "hsl(221.2 75% 45%)" },
    yellow: { name: "Yellow", page: "hsl(45 30% 98%)", accent: "hsl(46 82% 48%)" },
    maroon: { name: "Maroon", page: "hsl(347 10% 97%)", accent: "hsl(347 70% 22%)" },
    dark: { name: "Dark", page: "hsl(240 10% 3.9%)", accent: "hsl(217.2 91.2% 59.8%)" },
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
 * The theme: dark mode on or off, and the colour theme used when it's off.
 * `theme` is the one showing (dark, or the colour), saved under storageKey as
 * before; the colour is saved apart (`${storageKey}-color`) so turning dark
 * mode off goes back to it.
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
        root.classList.add(theme);
    }, [theme]);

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
