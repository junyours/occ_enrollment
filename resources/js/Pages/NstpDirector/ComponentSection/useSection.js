import { create } from 'zustand';

export const useSection = create((set) => ({
    addingSection: false,
    setAddingSection: (addingSection) => set({ addingSection }),
}));
