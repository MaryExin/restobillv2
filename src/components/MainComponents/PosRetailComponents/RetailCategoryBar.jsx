import React, { useCallback, useEffect, useRef, useState } from "react";
import { FaChevronLeft, FaChevronRight } from "react-icons/fa";

const chipStyle = (isActive) =>
  isActive
    ? {
        background:
          "linear-gradient(180deg, var(--app-accent) 0%, var(--app-accent-secondary) 100%)",
        color: "#fff",
        boxShadow: "0 4px 12px var(--app-accent-glow)",
      }
    : {
        border: "1px solid var(--app-border)",
        color: "var(--app-text)",
        background: "var(--app-surface)",
      };

const arrowStyle = {
  border: "1px solid var(--app-border)",
  color: "var(--app-text)",
  background: "var(--app-surface)",
};

// Retail POS: the category sidebar is hidden, so categories show as a
// horizontal, scrollable row of tabs above the product grid.
// allValue: the value passed to onSelect for the "All Items" tab.
const RetailCategoryBar = ({ categories = [], allValue, selected, onSelect }) => {
  const scrollRef = useRef(null);
  const [canScrollLeft, setCanScrollLeft] = useState(false);
  const [canScrollRight, setCanScrollRight] = useState(false);

  const updateArrows = useCallback(() => {
    const el = scrollRef.current;
    if (!el) return;
    setCanScrollLeft(el.scrollLeft > 4);
    setCanScrollRight(el.scrollLeft + el.clientWidth < el.scrollWidth - 4);
  }, []);

  useEffect(() => {
    const el = scrollRef.current;
    if (!el) return undefined;
    updateArrows();
    el.addEventListener("scroll", updateArrows, { passive: true });
    const observer =
      typeof ResizeObserver !== "undefined"
        ? new ResizeObserver(updateArrows)
        : null;
    observer?.observe(el);
    return () => {
      el.removeEventListener("scroll", updateArrows);
      observer?.disconnect();
    };
  }, [updateArrows, categories.length]);

  const scrollByPage = (direction) => {
    const el = scrollRef.current;
    if (!el) return;
    el.scrollBy({ left: direction * el.clientWidth * 0.7, behavior: "smooth" });
  };

  // A regular mouse wheel scrolls the tabs sideways.
  const handleWheel = (e) => {
    const el = scrollRef.current;
    if (!el || Math.abs(e.deltaY) <= Math.abs(e.deltaX)) return;
    el.scrollLeft += e.deltaY;
  };

  if (!categories.length) return null;

  const tabs = [
    { value: allValue, label: "All Items" },
    ...categories.map((cat) => ({
      value: cat.item_category,
      label: cat.item_category,
    })),
  ];

  return (
    <div className="flex items-center gap-2 px-4 pb-3 shrink-0">
      {canScrollLeft && (
        <button
          type="button"
          aria-label="Scroll categories left"
          onClick={() => scrollByPage(-1)}
          className="flex items-center justify-center w-9 h-9 rounded-full shrink-0"
          style={arrowStyle}
        >
          <FaChevronLeft size={12} />
        </button>
      )}

      <div
        ref={scrollRef}
        role="tablist"
        aria-label="Product categories"
        onWheel={handleWheel}
        className="flex items-center flex-1 min-w-0 gap-2 overflow-x-auto no-scrollbar scroll-smooth"
      >
        {tabs.map((tab) => {
          const isActive = selected === tab.value;
          return (
            <button
              key={tab.value}
              type="button"
              role="tab"
              aria-selected={isActive}
              onClick={(e) => {
                onSelect(tab.value);
                e.currentTarget.scrollIntoView({
                  behavior: "smooth",
                  block: "nearest",
                  inline: "nearest",
                });
              }}
              className="shrink-0 rounded-full px-4 py-2 text-xs font-[Poppins-SemiBold] uppercase tracking-wide transition-all"
              style={chipStyle(isActive)}
            >
              {tab.label}
            </button>
          );
        })}
      </div>

      {canScrollRight && (
        <button
          type="button"
          aria-label="Scroll categories right"
          onClick={() => scrollByPage(1)}
          className="flex items-center justify-center w-9 h-9 rounded-full shrink-0"
          style={arrowStyle}
        >
          <FaChevronRight size={12} />
        </button>
      )}
    </div>
  );
};

export default RetailCategoryBar;
