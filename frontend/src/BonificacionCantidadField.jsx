export default function BonificacionCantidadField({ id, value, onChange, disabled = false, error = '', errorId }) {
  return <div className="line-item-control bonus-quantity-control">
    <label htmlFor={id}>Unidades bonificadas</label>
    <input
      id={id}
      aria-label="Unidades bonificadas"
      aria-invalid={error ? 'true' : undefined}
      aria-describedby={error ? errorId : undefined}
      inputMode="decimal"
      value={value}
      onChange={onChange}
      placeholder="0"
      disabled={disabled}
    />
    {error ? <span className="field-validation-error" id={errorId}>{error}</span>
      : <small>Se despachan sin cobro y quedan fuera del documento comercial no fiscal y de la cuenta por cobrar.</small>}
  </div>;
}
