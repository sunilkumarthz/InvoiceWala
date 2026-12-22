import React, { useState } from "react";
import { X, Eye, EyeOff } from "lucide-react";

interface ModernInputProps extends React.InputHTMLAttributes<HTMLInputElement> {
  label?: string;
  icon?: React.ReactNode;
  clearable?: boolean;
  onClear?: () => void;
  badge?: string;
  hint?: string;
  error?: string;
}

export const ModernInput: React.FC<ModernInputProps> = ({
  label,
  icon,
  clearable = false,
  onClear,
  badge,
  hint,
  error,
  type = "text",
  className = "",
  value,
  onChange,
  ...props
}) => {
  const [showPassword, setShowPassword] = useState(false);
  const isPasswordType = type === "password";
  const actualType = isPasswordType ? (showPassword ? "text" : "password") : type;

  return (
    <div className="w-full space-y-1.5">
      {label && (
        <div className="flex items-center justify-between text-xs font-semibold text-slate-300">
          <label className="flex items-center gap-1.5">
            {label}
          </label>
          {badge && (
            <span className="text-[10px] font-mono text-emerald-400 bg-emerald-500/10 border border-emerald-500/20 px-1.5 py-0.2 rounded">
              {badge}
            </span>
          )}
        </div>
      )}

      <div className="relative flex items-center">
        {icon && (
          <div className="absolute left-3.5 text-slate-500 pointer-events-none flex items-center justify-center">
            {icon}
          </div>
        )}

        <input
          type={actualType}
          value={value}
          onChange={onChange}
          className={`w-full py-2.5 bg-[#070B14] hover:bg-[#0A1224] border rounded-xl text-xs text-white placeholder:text-slate-500 transition-all shadow-inner focus:outline-none ${
            error
              ? "border-rose-500/60 focus:border-rose-500 focus:ring-2 focus:ring-rose-500/20"
              : "border-white/10 hover:border-white/20 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 focus:bg-[#0A1224]"
          } ${icon ? "pl-9" : "pl-3.5"} ${
            clearable || isPasswordType ? "pr-10" : "pr-3.5"
          } ${className}`}
          {...props}
        />

        <div className="absolute right-3 flex items-center gap-1.5">
          {clearable && value && (
            <button
              type="button"
              onClick={onClear}
              className="p-1 text-slate-500 hover:text-white transition-colors cursor-pointer rounded"
              title="Clear text"
            >
              <X className="w-3.5 h-3.5" />
            </button>
          )}

          {isPasswordType && (
            <button
              type="button"
              onClick={() => setShowPassword(!showPassword)}
              className="p-1 text-slate-400 hover:text-white transition-colors cursor-pointer rounded"
              title={showPassword ? "Hide password" : "Show password"}
            >
              {showPassword ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
            </button>
          )}
        </div>
      </div>

      {error ? (
        <p className="text-[11px] text-rose-400 mt-1 animate-in fade-in">{error}</p>
      ) : hint ? (
        <p className="text-[11px] text-slate-500 mt-1">{hint}</p>
      ) : null}
    </div>
  );
};
