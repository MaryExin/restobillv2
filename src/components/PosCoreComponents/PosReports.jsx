import React, { useState } from "react";
import { createPortal } from "react-dom";
import {
  FaChartLine,
  FaCalendarDay,
  FaClock,
  FaHistory,
  FaBoxOpen,
  FaFileInvoice,
  FaPrint,
  FaUsers,
  FaUserFriends,
  FaUndo,
  FaTrashAlt,
  FaListUl,
  FaSyncAlt,
  FaTimes,
  FaCode,
  FaCalendarAlt,
  FaTable,
  FaCalendarCheck,
  FaBook,
} from "react-icons/fa";
import { useTheme } from "../../context/ThemeContext";
import useApiHost from "../../hooks/useApiHost";
import { getCurrentUserRole } from "../../utils/getCurrentUserRole";
import { posAuthenticatedFetch } from "../../utils/posAuthenticatedFetch";
import useZustandLoginCred from "../../context/useZustandLoginCred";
import { hasPosReportAccess } from "../../utils/posRoleAccess";
import {
  usePosDeveloperSession,
  usePosRoleAccessVersion,
} from "../../hooks/usePosRoleAccessConfig";

import lazyDialog from "../common/lazyDialog";
import TutorialTip from "../common/TutorialTip";

// Each report loads and mounts only when it is first opened.
const DashboardModal = lazyDialog(
  () => import("../MainComponents/ReportsModal/DashboardModal"),
);
const DailySalesModal = lazyDialog(
  () => import("../MainComponents/ReportsModal/DailySalesModal"),
);
const HourlySalesModal = lazyDialog(
  () => import("../MainComponents/ReportsModal/HourlySalesModal"),
);
const SalesPerProductModal = lazyDialog(
  () => import("../MainComponents/ReportsModal/SalesPerProductModal"),
);
const TransactionsModal = lazyDialog(
  () => import("../MainComponents/ReportsModal/TransactionsModal"),
);
const BirESalesModal = lazyDialog(
  () => import("../MainComponents/ReportsModal/BIRESalesModal"),
);
const RefundsModal = lazyDialog(
  () => import("../MainComponents/ReportsModal/RefundsModal"),
);
const VoidsModal = lazyDialog(
  () => import("../MainComponents/ReportsModal/VoidsModal"),
);
const CustomersModal = lazyDialog(
  () => import("../MainComponents/ReportsModal/CustomersModal"),
);
const LogsModal = lazyDialog(
  () => import("../MainComponents/ReportsModal/LogsModal"),
);
const ModalXml = lazyDialog(
  () => import("../Modals/ModalXml"),
);
const ZReadingView = lazyDialog(
  () => import("../MainComponents/ReportsModal/ZReadingView"),
);
const ZReadingMonthlyView = lazyDialog(
  () => import("../MainComponents/ReportsModal/ZReadingMonthlyView"),
);
const PricingDashboard = lazyDialog(
  () => import("../MainComponents/ReportsModal/PricingDashboard"),
);
const MonthlySalesModal = lazyDialog(
  () => import("../MainComponents/ReportsModal/MonthlySalesModal"),
);
const SalesPerItemPerDateModal = lazyDialog(
  () => import("../MainComponents/ReportsModal/SalesPerItemPerDateModal"),
);
const EJournalReportModal = lazyDialog(
  () => import("../MainComponents/ReportsModal/EJournalReportModal"),
);
const CustomerHeadCountModal = lazyDialog(
  () => import("../MainComponents/ReportsModal/CustomerHeadCountModal"),
);

const MenuCard = ({
  icon: Icon,
  label,
  onClick,
  color = "text-blue-500",
  disabled = false,
  isDark,
}) => (
  <button
    onClick={disabled ? undefined : onClick}
    disabled={disabled}
    className={`group relative flex min-h-[140px] flex-col items-center justify-center gap-4 rounded-[24px] border-2 p-6 text-center transition-all duration-300 ${
      disabled
        ? isDark
          ? "cursor-not-allowed border-slate-800 bg-slate-900/70 opacity-60"
          : "cursor-not-allowed border-slate-200 bg-slate-100 opacity-70"
        : isDark
          ? "border-blue-500/30 bg-white/[0.04] hover:-translate-y-1 hover:border-blue-500 hover:bg-white/[0.08] hover:shadow-[0_18px_45px_rgba(59,130,246,0.2)]"
          : "border-blue-100 bg-white hover:-translate-y-1 hover:border-blue-500 hover:bg-slate-50 hover:shadow-[0_18px_40px_rgba(59,130,246,0.15)]"
    }`}
  >
    <div
      className={`text-[30px] transition-transform duration-300 ${
        disabled
          ? isDark
            ? "text-slate-600"
            : "text-slate-400"
          : "group-hover:scale-110"
      }`}
      style={{ color: !disabled ? color : undefined }}
    >
      <Icon />
    </div>

    <span
      className={`text-sm font-semibold leading-tight ${
        disabled
          ? isDark
            ? "text-slate-500"
            : "text-slate-400"
          : isDark
            ? "text-slate-200"
            : "text-slate-700"
      }`}
    >
      {label}
    </span>

    {disabled && (
      <span
        className={`absolute right-3 top-3 rounded-full px-2.5 py-1 text-[10px] font-medium ${
          isDark ? "bg-slate-800 text-slate-400" : "bg-slate-200 text-slate-500"
        }`}
      >
        Soon
      </span>
    )}
  </button>
);

const PosReports = ({
  open,
  onClose,
  terminalNumber,
  categoryCode,
  unitCode,
}) => {
  const { theme } = useTheme();
  const isDark = theme === "dark";
  const [activeModal, setActiveModal] = useState(null);
  const [zReadingData, setZReadingData] = useState(null);
  const [isLoadingZReading, setIsLoadingZReading] = useState(false);
  const [zReadingMonthlyData, setZReadingMonthlyData] = useState(null);
  const [isLoadingZReadingMonthly, setIsLoadingZReadingMonthly] = useState(false);
  const [eJournalData, setEJournalData] = useState(null);
  const [isLoadingEJournal, setIsLoadingEJournal] = useState(false);
  const apiHost = useApiHost();
  const { roles } = useZustandLoginCred();
  const roleAccessVersion = usePosRoleAccessVersion();
  const developerMode = usePosDeveloperSession();

  // Authentication check for Price Change button
  const currentUserName = localStorage.getItem("username");

  if (!open) return null;

  const handleZReadingClick = () => {
    setActiveModal("zreadingview");
    setZReadingData(null);
  };

  const handleFilterZReading = async (selectedDate) => {
    try {
      if (!selectedDate) {
        alert("Please select a date first.");
        return;
      }

      setIsLoadingZReading(true);
      setZReadingData(null);

      const res = await posAuthenticatedFetch(
        `${apiHost}/api/reprint_z_reading.php`,
        {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
          },
          body: JSON.stringify({
            selectedDate,
            categoryCode:
              localStorage.getItem("posBusinessCategoryCode") || "",
            unitCode: localStorage.getItem("posBusinessUnitCode") || "",
            terminalNumber: localStorage.getItem("posTerminalNumber") || "1",
            role: getCurrentUserRole(),
          }),
        },
      );

      const json = await res.json();

      if (!res.ok || !json.success) {
        throw new Error(
          json.message || "Failed to load Z-Reading reprint data.",
        );
      }

      setZReadingData(json.data);
    } catch (error) {
      console.error("Z-Reading reprint error:", error);
      alert(error.message || "Failed to load Z-Reading reprint.");
      setZReadingData(null);
    } finally {
      setIsLoadingZReading(false);
    }
  };

  const handleZReadingMonthlyClick = () => {
    setActiveModal("zreadingmonthlyview");
    setZReadingMonthlyData(null);
  };

  const handleFilterZReadingMonthly = async (dateFrom, dateTo) => {
    try {
      if (!dateFrom || !dateTo) {
        alert("Please select both Date From and Date To.");
        return;
      }

      setIsLoadingZReadingMonthly(true);
      setZReadingMonthlyData(null);

      const res = await posAuthenticatedFetch(
        `${apiHost}/api/reprint_z_reading_monthly.php`,
        {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
          },
          body: JSON.stringify({
            dateFrom,
            dateTo,
            categoryCode:
              localStorage.getItem("posBusinessCategoryCode") || "",
            unitCode: localStorage.getItem("posBusinessUnitCode") || "",
            terminalNumber: localStorage.getItem("posTerminalNumber") || "1",
            role: getCurrentUserRole(),
          }),
        },
      );

      const json = await res.json();

      if (!res.ok || !json.success) {
        throw new Error(
          json.message || "Failed to load Z-Reading Monthly data.",
        );
      }

      setZReadingMonthlyData(json.data);
    } catch (error) {
      console.error("Z-Reading Monthly error:", error);
      alert(error.message || "Failed to load Z-Reading Monthly.");
      setZReadingMonthlyData(null);
    } finally {
      setIsLoadingZReadingMonthly(false);
    }
  };

  const handleEJournalClick = () => {
    setActiveModal("ejournal");
    setEJournalData(null);
  };

  const handleFilterEJournal = async ({
    dateFrom,
    dateTo,
    transactionId,
    invoiceNo,
    refundNo,
    voidNo,
  }) => {
    try {
      const hasIdSearch = transactionId || invoiceNo || refundNo || voidNo;

      if (!hasIdSearch && (!dateFrom || !dateTo)) {
        alert(
          "Please select both Date From and Date To, or search by Transaction ID / Invoice Number / Refund Number / Void Number.",
        );
        return;
      }

      setIsLoadingEJournal(true);
      setEJournalData(null);

      const res = await posAuthenticatedFetch(`${apiHost}/api/e_journal_report.php`, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
        },
        body: JSON.stringify({
          dateFrom,
          dateTo,
          transactionId,
          invoiceNo,
          refundNo,
          voidNo,
          categoryCode: localStorage.getItem("posBusinessCategoryCode") || "",
          unitCode: localStorage.getItem("posBusinessUnitCode") || "",
          terminalNumber: localStorage.getItem("posTerminalNumber") || "1",
          role: getCurrentUserRole(),
        }),
      });

      const json = await res.json();

      if (!res.ok || !json.success) {
        throw new Error(json.message || "Failed to load E-Journal report.");
      }

      setEJournalData(json.data || []);
    } catch (error) {
      console.error("E-Journal report error:", error);
      alert(error.message || "Failed to load E-Journal report.");
      setEJournalData(null);
    } finally {
      setIsLoadingEJournal(false);
    }
  };

  // Standard report items
  const reportItems = [
    {
      label: "Dashboard",
      icon: FaChartLine,
      color: "#3b82f6",
      action: () => setActiveModal("dashboard"),
    },
    {
      label: "Daily Sales",
      icon: FaCalendarDay,
      color: "#8b5cf6",
      action: () => setActiveModal("daily"),
    },
    {
      label: "Hourly Sales",
      icon: FaClock,
      color: "#f59e0b",
      action: () => setActiveModal("hourly"),
    },
    {
      label: "Transactions",
      icon: FaHistory,
      color: "#0ea5e9",
      action: () => setActiveModal("transactions"),
    },
    {
      label: "Sales Per Item",
      icon: FaBoxOpen,
      color: "#f97316",
      action: () => setActiveModal("perProduct"),
    },
    {
      label: "BIR E-Sales",
      icon: FaFileInvoice,
      color: "#06b6d4",
      action: () => setActiveModal("birESales"),
    },
    {
      label: "Z-Reading",
      icon: FaPrint,
      color: "#eab308",
      action: handleZReadingClick,
    },
    {
      label: "Z-Reading Monthly",
      icon: FaCalendarCheck,
      color: "#ca8a04",
      action: handleZReadingMonthlyClick,
    },
    {
      label: "Customers",
      icon: FaUsers,
      color: "#6366f1",
      action: () => setActiveModal("customers"),
    },
    {
      label: "Refunds",
      icon: FaUndo,
      color: "#ea580c",
      action: () => setActiveModal("refunds"),
    },
    {
      label: "Voids",
      icon: FaTrashAlt,
      color: "#f43f5e",
      action: () => setActiveModal("voids"),
    },
    {
      label: "Logs",
      icon: FaListUl,
      color: "#64748b",
      action: () => setActiveModal("logs"),
    },
    // { label: "Sync Data", icon: FaSyncAlt, color: "#60a5fa", comingSoon: true },
    {
      label: "XML",
      icon: FaCode,
      color: "#10b981",
      action: () => setActiveModal("xml"),
    },
    {
      label: "Monthly Sales",
      icon: FaCalendarAlt,
      color: "#9333ea",
      action: () => setActiveModal("monthlySales"),
    },
    {
      label: "Sales Per Item Per Date",
      icon: FaTable,
      color: "#0d9488",
      action: () => setActiveModal("salesPerItemPerDate"),
    },
    {
      label: "E-Journal Report",
      icon: FaBook,
      color: "#475569",
      action: handleEJournalClick,
    },
    {
      label: "Customer Head Count",
      icon: FaUserFriends,
      color: "#4f46e5",
      action: () => setActiveModal("customerHeadCount"),
    },
  ];
  const accessibleReportItems = reportItems.filter((item) =>
    hasPosReportAccess(roles, item.label, developerMode),
  );
  void roleAccessVersion;

  // Logic: Append Price Change button if current user is 'LightemAdmin'
  // if (currentUserName === "LightemAdmin") {
  //   reportItems.push({
  //     label: "Price Change",
  //     icon: FaTag,
  //     color: "#ec4899",
  //     action: () => setActiveModal("priceChange"),
  //   });
  // }

  return createPortal(
    <>
      <div
        className={`fixed inset-0 z-[99999] flex items-center justify-center p-4 backdrop-blur-sm ${
          isDark ? "bg-black/65" : "bg-slate-900/40"
        }`}
        onClick={(e) => e.target === e.currentTarget && onClose()}
      >
        <div
          className={`relative flex w-full max-w-[980px] flex-col overflow-hidden rounded-[30px] border-2 shadow-2xl ${
            isDark
              ? "bg-[#0f172a] border-blue-500/20"
              : "bg-[#f8fafc] border-blue-100"
          }`}
        >
          {/* Header Section */}
          <div
            className={`border-b-2 px-6 py-6 sm:px-8 ${
              isDark
                ? "border-white/10 bg-white/[0.03]"
                : "border-slate-200 bg-white"
            }`}
          >
            <div className="flex items-start justify-between gap-4">
              <div>
                <div className="text-sm font-semibold text-blue-500">
                  Reports
                </div>
                <h2
                  className={`mt-1 text-3xl font-bold tracking-tight sm:text-4xl ${
                    isDark ? "text-white" : "text-slate-900"
                  }`}
                >
                  Reports & Analytics
                </h2>
              </div>

              <div className="flex items-center gap-2">
                <TutorialTip section="POS Reports" title="How to use POS Reports" />

                <button
                  onClick={onClose}
                  className={`flex h-11 w-11 items-center justify-center rounded-2xl border-2 transition-all active:scale-90 ${
                    isDark
                      ? "bg-white/[0.04] border-white/10 text-slate-300 hover:bg-rose-500 hover:border-rose-500 hover:text-white"
                      : "bg-white border-slate-200 text-slate-500 hover:bg-rose-500 hover:border-rose-500 hover:text-white"
                  }`}
                >
                  <FaTimes size={16} />
                </button>
              </div>
            </div>
          </div>

          {/* Grid Layout for Menu Cards */}
          <div className="px-6 py-6 sm:px-8 sm:py-8 overflow-y-auto max-h-[70vh]">
            <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
              {accessibleReportItems.map((item) => (
                <MenuCard
                  key={item.label}
                  {...item}
                  onClick={item.action}
                  disabled={item.comingSoon}
                  isDark={isDark}
                />
              ))}
            </div>
          </div>
        </div>
      </div>

      {/* Report Modals */}
      <DashboardModal
        isOpen={activeModal === "dashboard"}
        onClose={() => setActiveModal(null)}
      />
      <DailySalesModal
        isOpen={activeModal === "daily"}
        onClose={() => setActiveModal(null)}
      />
      <HourlySalesModal
        isOpen={activeModal === "hourly"}
        onClose={() => setActiveModal(null)}
      />
      <SalesPerProductModal
        isOpen={activeModal === "perProduct"}
        onClose={() => setActiveModal(null)}
      />
      <TransactionsModal
        isOpen={activeModal === "transactions"}
        onClose={() => setActiveModal(null)}
      />
      <BirESalesModal
        isOpen={activeModal === "birESales"}
        onClose={() => setActiveModal(null)}
      />

      <ZReadingView
        isOpen={activeModal === "zreadingview"}
        onClose={() => {
          setActiveModal(null);
          setZReadingData(null);
          setIsLoadingZReading(false);
        }}
        reportData={zReadingData}
        isLoading={isLoadingZReading}
        onFilter={handleFilterZReading}
      />

      <ZReadingMonthlyView
        isOpen={activeModal === "zreadingmonthlyview"}
        onClose={() => {
          setActiveModal(null);
          setZReadingMonthlyData(null);
          setIsLoadingZReadingMonthly(false);
        }}
        reportData={zReadingMonthlyData}
        isLoading={isLoadingZReadingMonthly}
        onFilter={handleFilterZReadingMonthly}
      />

      <EJournalReportModal
        isOpen={activeModal === "ejournal"}
        onClose={() => {
          setActiveModal(null);
          setEJournalData(null);
          setIsLoadingEJournal(false);
        }}
        reportData={eJournalData}
        isLoading={isLoadingEJournal}
        onFilter={handleFilterEJournal}
      />

      <RefundsModal
        isOpen={activeModal === "refunds"}
        onClose={() => setActiveModal(null)}
      />
      <VoidsModal
        isOpen={activeModal === "voids"}
        onClose={() => setActiveModal(null)}
      />
      <CustomersModal
        isOpen={activeModal === "customers"}
        onClose={() => setActiveModal(null)}
      />
      <LogsModal
        isOpen={activeModal === "logs"}
        onClose={() => setActiveModal(null)}
      />
      <ModalXml
        isOpen={activeModal === "xml"}
        onClose={() => setActiveModal(null)}
      />
      <PricingDashboard
        isOpen={activeModal === "priceChange"}
        onClose={() => setActiveModal(null)}
      />
      <MonthlySalesModal
        isOpen={activeModal === "monthlySales"}
        onClose={() => setActiveModal(null)}
      />
      <SalesPerItemPerDateModal
        isOpen={activeModal === "salesPerItemPerDate"}
        onClose={() => setActiveModal(null)}
      />
      <CustomerHeadCountModal
        isOpen={activeModal === "customerHeadCount"}
        onClose={() => setActiveModal(null)}
      />

      {/* Price Change Modal Placeholder
      {activeModal === "priceChange" && (
         <div className="fixed inset-0 z-[100001] bg-black/60 backdrop-blur-md flex items-center justify-center p-4">
             <div className="w-full max-w-md p-8 bg-white shadow-2xl rounded-3xl">
                 <h2 className="mb-4 text-2xl font-bold">Price Change Module</h2>
                 <p className="mb-6 text-slate-600">Enter the logic here for updating item prices.</p>
                 <button 
                    onClick={() => setActiveModal(null)}
                    className="w-full py-3 font-bold text-white bg-blue-600 rounded-xl"
                 >
                    CLOSE
                 </button>
             </div>
         </div>
      )} */}
    </>,
    document.body,
  );
};

export default PosReports;
