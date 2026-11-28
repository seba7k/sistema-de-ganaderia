import 'modelos.dart';

String normalizarDiio(String valor) =>
    valor.toUpperCase().replaceAll(RegExp(r'\s+', unicode: true), '');

/// Null cuando el formato PCRE requiere que la validación se haga en el servidor.
bool? cumpleFormatoDiio(String diio, String formato) {
  if (formato.isEmpty) return true;
  final inicio = formato[0];
  final cierre =
      const {'(': ')', '[': ']', '{': '}', '<': '>'}[inicio] ?? inicio;
  final fin = formato.lastIndexOf(cierre);
  if (fin <= 0) return null;
  final opciones = formato.substring(fin + 1);
  final patron = formato.substring(1, fin);
  if (!RegExp(r'^[imsu]*$').hasMatch(opciones) ||
      RegExp(r'\\(?:[AZzKRXNC0-9]|g[<{]|x\{|[pP]\{)|\[\[:|\(\?(?![:=!]|<[=!])')
          .hasMatch(patron)) {
    return null;
  }
  try {
    return RegExp(
      patron,
      caseSensitive: !opciones.contains('i'),
      multiLine: opciones.contains('m'),
      dotAll: opciones.contains('s'),
      unicode: opciones.contains('u'),
    ).hasMatch(diio);
  } on FormatException {
    return null;
  }
}

String? identificacionTraslado(Animal objetivo, List<Animal> animales) {
  for (final identificacion in [
    objetivo.diio,
    objetivo.interno,
    objetivo.eid,
  ].whereType<String>()) {
    final valor = identificacion.trim();
    if (valor.isEmpty) continue;
    final texto = valor.toUpperCase();
    final diio = normalizarDiio(valor);
    final eid = valor.replaceAll(' ', '');
    final coincidencias = animales.where(
      (animal) =>
          animal.diio?.toUpperCase() == texto ||
          animal.diio?.toUpperCase() == diio ||
          animal.interno?.toUpperCase() == texto ||
          animal.eid == eid,
    );
    if (coincidencias.length == 1 && coincidencias.first.id == objetivo.id) {
      return valor;
    }
  }
  return null;
}
