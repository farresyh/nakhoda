"use client";

import { useState } from "react";
import { Calendar } from "primereact/calendar";
import Label from "./Label";
import { CalenderIcon } from "../../icons";

type DateValue = Date | Date[] | (Date | null)[] | null;

type PropsType = {
  id: string;
  mode?: "single" | "multiple" | "range" | "time";
  onChange?: (value: DateValue) => void;
  defaultDate?: Date;
  label?: string;
  placeholder?: string;
};

// ADR-076: PrimeReact primitive (unstyled, root-level PrimeReactProvider). Was flatpickr
// (a separate third-party library, imperatively attached via useEffect) before — Calendar
// replaces it outright, so `flatpickr`/`flatpickr.css` are dropped entirely (only this file
// used them; see docs/progress.md for the grep confirming that). No real call site in the app
// uses this component today (only the form-elements demo page), so this is the primitive
// landing with light day-grid styling, not a pixel-for-pixel match against production usage.
export default function DatePicker({
  id,
  mode = "single",
  onChange,
  label,
  defaultDate,
  placeholder,
}: PropsType) {
  const [value, setValue] = useState<DateValue>(defaultDate ?? null);
  const selectionMode = mode === "time" ? "single" : mode;

  return (
    <div>
      {label && <Label htmlFor={id}>{label}</Label>}

      <Calendar
        inputId={id}
        value={value as never}
        onChange={(e) => {
          const next = (e.value ?? null) as DateValue;
          setValue(next);
          onChange?.(next);
        }}
        selectionMode={selectionMode as "single"}
        timeOnly={mode === "time"}
        dateFormat="yy-mm-dd"
        placeholder={placeholder}
        showIcon
        icon={<CalenderIcon className="size-6" />}
        appendTo={typeof window !== "undefined" ? document.body : undefined}
        pt={{
          root: { className: "relative block w-full" },
          input: {
            className:
              "h-11 w-full rounded-lg border appearance-none px-4 py-2.5 text-sm shadow-theme-xs placeholder:text-gray-400 focus:outline-hidden focus:ring-3 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-white/30 bg-transparent text-gray-800 border-gray-300 focus:border-brand-300 focus:ring-brand-500/20 dark:border-gray-700 dark:focus:border-brand-800",
          },
          dropdownButton: {
            root: {
              className:
                "absolute right-3 top-1/2 -translate-y-1/2 text-gray-500 dark:text-gray-400",
            },
          },
          panel: {
            className:
              "mt-1 rounded-lg border border-gray-200 bg-white p-3 shadow-theme-lg dark:border-gray-800 dark:bg-gray-900",
          },
          header: {
            className:
              "mb-2 flex items-center justify-between text-sm font-medium text-gray-800 dark:text-white/90",
          },
          previousButton: {
            className:
              "flex h-7 w-7 items-center justify-center rounded-md text-gray-500 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-white/5",
          },
          nextButton: {
            className:
              "flex h-7 w-7 items-center justify-center rounded-md text-gray-500 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-white/5",
          },
          table: { className: "w-full border-collapse" },
          tableHeaderCell: {
            className: "pb-2 text-xs font-medium uppercase text-gray-500",
          },
          day: { className: "p-0.5 text-center" },
          dayLabel: ({ context }: { context: { selected: boolean; today: boolean; disabled: boolean } }) => ({
            className: `flex h-8 w-8 items-center justify-center rounded-md text-sm ${
              context.disabled
                ? "cursor-not-allowed text-gray-300 dark:text-gray-700"
                : "cursor-pointer text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-white/5"
            } ${context.selected ? "bg-brand-500 text-brand-950 hover:bg-brand-500" : ""} ${
              context.today && !context.selected ? "font-semibold text-brand-600 dark:text-brand-400" : ""
            }`,
          }),
        }}
      />
    </div>
  );
}
