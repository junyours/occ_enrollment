import { toast } from 'sonner';

/**
 * Downloads these rows as an Excel file with one sheet. `columns` has the headings with
 * their width in characters, and each row is an object with those same headings.
 */
export async function saveExcel(fileName, sheetName, columns, rows) {
    try {
        // Only loaded once someone wants a file.
        const { utils, writeFile } = await import('xlsx');
        const sheet = utils.json_to_sheet(rows, { header: Object.keys(columns) });
        sheet['!cols'] = Object.values(columns).map((wch) => ({ wch }));

        const book = utils.book_new();
        utils.book_append_sheet(book, sheet, sheetName);
        writeFile(book, `${fileName}.xlsx`);
    } catch (error) {
        console.error('Error making the Excel file:', error);
        toast.error('The Excel file could not be made. Please try again.');
    }
}
