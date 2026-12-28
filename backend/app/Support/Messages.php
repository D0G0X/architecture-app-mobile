<?php

namespace App\Support;

final class Messages
{
    public const ACTION_COMPLETED = 'Operación realizada correctamente.';
    public const UNEXPECTED = 'Ocurrió un error inesperado.';
    public const LOGIN_SUCCESS = 'Sesión iniciada correctamente.';
    public const INVALID_CREDENTIALS = 'Correo o contraseña incorrectos.';
    public const UNAUTHORIZED = 'La sesión no es válida o ha expirado.';
    public const MFA_CODE_INVALID = 'El código de autenticación no es válido.';
    public const MFA_SETUP_REQUIRED = 'Inicia la configuración de autenticación primero.';
    public const MFA_ALREADY_ENABLED = 'La autenticación multifactor ya está activa.';
    public const MFA_SETUP_STARTED = 'Configuración de autenticación iniciada.';
    public const MFA_ENABLED = 'Autenticación multifactor activada.';
    public const MFA_DISABLED = 'Autenticación multifactor desactivada.';

    public const PROJECT_CREATED = 'Obra creada correctamente.';
    public const PROJECT_UPDATED = 'Obra actualizada correctamente.';
    public const PROJECT_ARCHIVED = 'Obra archivada correctamente.';
    public const PROJECT_RESTORED = 'Obra restaurada correctamente.';
    public const PROJECT_UNAVAILABLE = 'La obra no existe o no está disponible.';

    public const RESIDENT_CREATED = 'Residente registrado correctamente.';
    public const RESIDENT_ASSIGNED = 'Residente asignado correctamente.';
    public const RESIDENT_REMOVED = 'Residente retirado correctamente.';
    public const RESIDENT_PASSWORD_POLICY = 'Usa al menos 12 caracteres, con mayúscula, minúscula, número y símbolo.';
    public const RESIDENT_PASSWORD_TOO_LONG = 'La contraseña no puede superar 72 bytes UTF-8.';
    public const RESIDENT_DUPLICATE_EMAIL = 'Ya existe una cuenta con ese correo.';

    public const BUDGET_EXISTS = 'La obra ya tiene un presupuesto cargado.';
    public const BUDGET_FILE_INVALID = 'No se pudo leer el archivo. Revisa las hojas y columnas. Admite Excel, ODS, CSV, PDF de hasta 24 páginas, JPG, PNG o WebP.';
    public const BUDGET_HEADER_INVALID = 'El archivo debe incluir categoría, descripción, unidad, cantidad y precio unitario.';
    public const BUDGET_NO_ITEMS = 'No se encontraron rubros válidos en el archivo.';
    public const BUDGET_SAVED = 'Presupuesto guardado correctamente.';
    public const BUDGET_DELETED = 'Presupuesto eliminado correctamente.';
    public const BUDGET_UNIT_INVALID = 'El presupuesto contiene una unidad no permitida.';
    public const BUDGET_FILE_TOO_LARGE = 'El archivo supera el límite permitido de 10 MB.';

    public const INCIDENT_CREATED = 'Imprevisto registrado correctamente.';
    public const INCIDENT_REASON_REQUIRED = 'Describe el imprevisto de la obra.';
    public const INCIDENT_REVIEWED = 'Revisión del imprevisto registrada.';
    public const INCIDENT_NOT_FOUND = 'No se encontró el imprevisto.';
    public const INCIDENT_REVIEW_REQUIRED = 'Escribe una observación para rechazar el imprevisto.';
    public const INCIDENT_ALREADY_REVIEWED = 'El imprevisto ya fue revisado.';
    public const INCIDENT_BUDGET_REQUIRED = 'Carga el presupuesto antes de aprobar un imprevisto.';
    public const INCIDENT_PRICE_REQUIRED = 'Ingresa el precio unitario para incorporar el rubro al presupuesto.';

    public const PROGRESS_AUTHOR_ONLY = 'Solo la persona autora puede corregir esta planilla.';
    public const PROGRESS_CORRECTION_ONLY_AFTER_RETURN = 'Solo se puede corregir una planilla devuelta.';
    public const PROGRESS_REVIEW_ONLY_PENDING = 'Solo se pueden revisar planillas pendientes de revisión.';
    public const PROGRESS_RECTIFICATION_CREATED = 'Rectificación enviada a revisión.';
    public const PROGRESS_RECTIFICATION_REASON_REQUIRED = 'Escribe el motivo de la rectificación.';
    public const PROGRESS_RECTIFICATION_ONLY_AFTER_APPROVAL = 'Solo se puede rectificar una planilla aprobada.';
    public const PROGRESS_CREATED = 'Planilla enviada a revisión.';
    public const PROGRESS_DUPLICATE_CONFLICT = 'El identificador de la planilla ya se usó con otros datos.';
    public const PROGRESS_NOT_FOUND = 'No se encontró la planilla.';
    public const PROGRESS_IDEMPOTENCY_REQUIRED = 'No se recibió la clave única de la planilla.';
    public const PROGRESS_IDEMPOTENCY_MISMATCH = 'La clave única no coincide con el identificador de la planilla.';
    public const PROGRESS_ITEM_NOT_FOUND = 'No se encontró el rubro de presupuesto.';
    public const PROGRESS_OBSERVATION_REQUIRED = 'Escribe una observación para devolver la planilla.';
    public const PROGRESS_PHOTO_INVALID = 'Solo se permiten fotografías JPG, PNG o WEBP.';
    public const PROGRESS_PHOTO_NOT_FOUND = 'No se encontró la fotografía.';
    public const PROGRESS_PHOTOS_MAXIMUM = 'Una planilla puede tener hasta seis fotografías.';
    public const PROGRESS_QUANTITY_EXCEEDED = 'La cantidad supera el saldo planificado del rubro.';
    public const PROGRESS_QUANTITY_INVALID = 'Ingresa una cantidad válida mayor a cero.';
    public const PROGRESS_REVIEWED = 'Revisión de planilla registrada.';
    public const PROGRESS_RETURNED = 'La planilla se devolvió al arquitecto para su corrección.';
    public const PROGRESS_UPDATED = 'Corrección guardada y enviada a revisión.';
    public const WORKER_ALLOCATION_TOTAL = 'La suma de los aportes debe ser igual a la cantidad del avance. Revisa el reparto.';
    public const WORKER_ALLOCATION_UNAVAILABLE = 'Selecciona trabajadores asignados a la obra y disponibles en la fecha del avance.';
    public const WORKER_ALLOCATION_TASK = 'La tarea debe corresponder a la persona y al rubro de esta obra.';
    public const PROGRESS_VOIDED = 'Planilla anulada correctamente.';
    public const PROGRESS_DATE_INVALID = 'Usa una fecha y hora válidas.';
    public const PROGRESS_DATE_RANGE_INVALID = 'El rango de fechas no es válido.';
    public const PROGRESS_DATE_OUTSIDE_PROJECT = 'La fecha del avance debe estar dentro del período de la obra.';
    public const PROGRESS_NOTES_TOO_LONG = 'La observación supera la longitud permitida.';
    public const PROGRESS_DECISION_INVALID = 'Selecciona una decisión válida.';
    public const PROGRESS_PHOTO_LIST_INVALID = 'La lista de fotografías no es válida.';
    public const PROGRESS_PHOTO_SELECTION_INVALID = 'La fotografía seleccionada no es válida.';
    public const PROGRESS_PROJECT_NOT_FOUND = 'No se encontró la obra.';
    public const PROGRESS_RESIDENT_NOT_FOUND = 'No se encontró la persona residente.';
    public const EXPENSE_CREATED = 'Gasto registrado correctamente.';
    public const EXPENSE_REVIEWED = 'Revisión del gasto registrada.';
    public const EXPENSE_UNAVAILABLE = 'No se encontró el gasto.';
    public const EXPENSE_STATUS_INVALID = 'El gasto ya fue revisado.';
    public const EXPENSE_AMOUNT_INVALID = 'Ingresa un monto válido mayor a cero.';
    public const EXPENSE_REVIEW_REASON_REQUIRED = 'Escribe una observación para rechazar el gasto.';

    public const CREW_PAY_INVALID = 'Revisa la fecha y los pagos. Selecciona de 1 a 100 trabajadores.';
    public const CREW_PAY_CATEGORY = 'Selecciona una categoría de esta obra.';
    public const CREW_PAY_DATE = 'Elige una fecha desde el inicio de la obra. Para una fecha futura, usa Preparar pagos.';
    public const CREW_PAY_EARLY = 'La fecha debe ser igual o posterior a la programada o a la entrega ya informada.';
    public const CREW_PAY_MEMBERS = 'Selecciona una sola vez a cada trabajador asignado a esta obra.';
    public const CREW_PAY_AMOUNT = 'Ingresa un monto positivo con hasta dos decimales por trabajador.';
    public const CREW_PAY_PENDING = 'Resuelve el pago pendiente antes de preparar otro para la misma persona.';
    public const CREW_PAY_UNAVAILABLE = 'Uno de los pagos ya se resolvió o no corresponde a la persona seleccionada.';
    public const CREW_PAY_DUPLICATE = 'Ya existe un pago confirmado para una de las personas en esa fecha.';
    public const CREW_PAY_CONFLICT = 'Este identificador ya se utilizó en otro pago. Actualiza el calendario.';
    public const CREW_PAY_FORBIDDEN = 'Solo el arquitecto puede preparar o confirmar pagos.';
    public const CREW_PAY_SAVED = 'Pagos registrados correctamente.';
    public const CREW_PAY_DELIVERY = 'Entrega de pago por confirmar · %s';
    public const CREW_PAY_DELIVERIES = 'Entregas por confirmar · %d personas';
    public const CREW_PAY_WAGES = 'Mano de obra · %s';
}
