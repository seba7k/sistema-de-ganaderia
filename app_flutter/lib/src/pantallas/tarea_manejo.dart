import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../estado/estado.dart';
import '../estado/sincronizacion.dart';
import '../modelos/modelos.dart';
import '../modelos/tareas_animal.dart';
import '../modelos/tareas_manejo.dart';
import '../tareas.dart';

class PantallaTareaManejo extends ConsumerStatefulWidget {
  const PantallaTareaManejo({
    super.key,
    required this.tarea,
    required this.volver,
  });

  final Tarea tarea;
  final VoidCallback volver;

  @override
  ConsumerState<PantallaTareaManejo> createState() =>
      _PantallaTareaManejoState();
}

class _PantallaTareaManejoState extends ConsumerState<PantallaTareaManejo> {
  final _form = GlobalKey<FormState>();
  final _texto = <String, String>{};
  final _opciones = <String, Object>{
    'unidad': 'KG',
    'base': 'TAL_CUAL',
    'numero_entrega': 1,
    'tipo': 'CURATIVO',
    'via': 'INTRAMUSCULAR',
    'origen': 'COMPRADO',
    'etapa': 'RECRIA',
  };
  final _animales = <int, Animal>{};
  final _fechaInicial = fechaVisible(fechaIso(DateTime.now()));
  String _consulta = '';
  bool _corral = false;
  bool _guardando = false;
  String? _error;

  String get _tipo => widget.tarea.tipo;
  String _valor(String campo) => _texto[campo]?.trim() ?? '';
  T? _opcion<T>(String campo) => _opciones[campo] as T?;
  double? _numero(String campo) =>
      double.tryParse(_valor(campo).replaceAll(',', '.'));
  String? _fecha(String campo, {String? inicial}) =>
      leerFecha(_texto[campo] ?? inicial ?? '', DateTime.now());

  Widget _campo(
    String id,
    String etiqueta, {
    String? inicial,
    String? ayuda,
    TextInputType? teclado,
    FormFieldValidator<String>? validar,
  }) => TextFormField(
    key: ValueKey(id),
    initialValue: inicial,
    keyboardType: teclado,
    decoration: InputDecoration(labelText: etiqueta, helperText: ayuda),
    onChanged: (valor) => setState(() => _texto[id] = valor),
    validator: validar,
  );

  Widget _campoFecha(String id, String etiqueta, {bool opcional = false}) =>
      _campo(
        id,
        etiqueta,
        inicial: opcional ? null : _fechaInicial,
        ayuda: 'DD/MM/AAAA',
        teclado: TextInputType.datetime,
        validar: (valor) {
          if (opcional && (valor ?? '').trim().isEmpty) return null;
          final fecha = leerFecha(valor ?? '', DateTime.now());
          if (fecha == null) {
            return 'Ingresá una fecha válida, de hoy o anterior.';
          }
          if (id == 'fecha_nacimiento') {
            final ingreso = _fecha('fecha', inicial: _fechaInicial);
            if (ingreso != null && fecha.compareTo(ingreso) > 0) {
              return 'El nacimiento debe ser anterior o igual al ingreso.';
            }
          }
          return null;
        },
      );

  Widget _campoNumero(
    String id,
    String etiqueta,
    double min,
    double max, {
    bool opcional = false,
  }) => _campo(
    id,
    etiqueta,
    teclado: const TextInputType.numberWithOptions(decimal: true),
    validar: (valor) {
      if (opcional && (valor ?? '').trim().isEmpty) return null;
      final numero = _numero(id);
      if (numero == null || !numero.isFinite || numero < min || numero > max) {
        return 'Ingresá un número entre $min y $max.';
      }
      return null;
    },
  );

  Widget _lista<T extends Object>(
    String id,
    String etiqueta,
    Map<T, String> valores, {
    bool opcional = false,
  }) => DropdownButtonFormField<T>(
    key: ValueKey(id),
    initialValue: valores.containsKey(_opciones[id]) ? _opcion<T>(id) : null,
    isExpanded: true,
    decoration: InputDecoration(labelText: etiqueta),
    items: [
      if (opcional) const DropdownMenuItem(child: Text('Sin corral')),
      for (final entrada in valores.entries)
        DropdownMenuItem(
          value: entrada.key,
          child: Text(entrada.value, overflow: TextOverflow.ellipsis),
        ),
    ],
    onChanged: (valor) => setState(() {
      if (valor == null) {
        _opciones.remove(id);
      } else {
        _opciones[id] = valor;
      }
    }),
    validator: (valor) =>
        !opcional && valor == null ? 'Elegí una opción.' : null,
  );

  Map<int, String> _corrales(Catalogo catalogo) => {
    for (final corral in catalogo.corrales)
      corral.id: '${corral.nombre} (${corral.ocupacion}/${corral.capacidad})',
  };

  List<Widget> _seleccionarAnimales(
    Catalogo catalogo, {
    bool multiple = false,
  }) {
    final resultados = buscarAnimales(
      catalogo.animales,
      _consulta,
      soloHembras: false,
    ).where((animal) => !_animales.containsKey(animal.id)).take(8);
    return [
      if (_animales.isNotEmpty)
        Wrap(
          spacing: 8,
          children: [
            for (final animal in _animales.values)
              InputChip(
                label: Text(animal.nombre),
                onDeleted: () => setState(() => _animales.remove(animal.id)),
              ),
          ],
        ),
      if (multiple || _animales.isEmpty) ...[
        TextFormField(
          key: const ValueKey('buscar-manejo'),
          autocorrect: false,
          decoration: const InputDecoration(
            labelText: 'Buscar animal',
            hintText: 'DIIO, EID o número interno',
          ),
          onChanged: (valor) => setState(() => _consulta = valor),
        ),
        if (_consulta.trim().isNotEmpty && resultados.isEmpty)
          const Text('No hay coincidencias disponibles.'),
        for (final animal in resultados)
          ListTile(
            key: ValueKey('manejo-animal-${animal.id}'),
            title: Text(animal.nombre),
            subtitle: Text(animal.categoria),
            onTap: () => setState(() {
              _animales[animal.id] = animal;
              if (!multiple) _consulta = '';
            }),
          ),
      ],
    ];
  }

  List<Widget> _destinatario(Catalogo catalogo) => [
    SegmentedButton<bool>(
      segments: const [
        ButtonSegment(value: false, label: Text('Animal')),
        ButtonSegment(value: true, label: Text('Corral')),
      ],
      selected: {_corral},
      onSelectionChanged: (valor) => setState(() {
        _corral = valor.single;
        _consulta = '';
        _error = null;
      }),
    ),
    if (_corral)
      _lista('corral_id', 'Corral', _corrales(catalogo))
    else
      ..._seleccionarAnimales(catalogo),
  ];

  List<Widget> _entrega(Catalogo catalogo) {
    final racion = catalogo.raciones
        .where((r) => r.id == _opcion<int>('racion_id'))
        .firstOrNull;
    final cantidad = _numero('cantidad');
    final materiaSeca = _opcion<String>('base') == 'MATERIA_SECA';
    final factor = _opcion<String>('unidad') == 'T' ? 1000 : 1;
    final kilos = cantidad != null && cantidad.isFinite && cantidad > 0
        ? cantidad *
              factor /
              (materiaSeca && racion != null && racion.materiaSeca > 0
                  ? racion.materiaSeca / 100
                  : 1)
        : null;
    return [
      ..._destinatario(catalogo),
      _lista('racion_id', 'Ración', {
        for (final r in catalogo.raciones) r.id: r.nombre,
      }),
      _campoNumero('cantidad', 'Cantidad entregada', 0.001, 100000),
      _lista('unidad', 'Unidad', const {'KG': 'Kilogramos', 'T': 'Toneladas'}),
      _lista('base', 'Base', const {
        'TAL_CUAL': 'Tal cual',
        'MATERIA_SECA': 'Materia seca',
      }),
      if (racion != null) Text('Materia seca: ${racion.materiaSeca} %'),
      if (racion != null && kilos != null)
        Text('Equivalente tal cual: ${kilos.toStringAsFixed(1)} kg'),
      _lista('numero_entrega', 'Número de entrega', {
        for (var n = 1; n <= 6; n++) n: '$n',
      }),
      _campoNumero(
        'kg_planificados',
        'Kilos planificados (opcional)',
        0,
        100000,
        opcional: true,
      ),
      const Text(
        'Si dejás el plan vacío, se calcula en el servidor al sincronizar.',
      ),
    ];
  }

  List<Widget> _tratamiento(Catalogo catalogo) {
    final producto = catalogo.productos
        .where((p) => p.id == _opcion<int>('insumo_id'))
        .firstOrNull;
    final dosis = _numero('dosis');
    final corral = _opcion<int>('corral_id');
    final cabezas = _corral
        ? (corral == null
              ? 0
              : catalogo.animales.where((a) => a.corralId == corral).length)
        : _animales.length;
    final fecha = _fecha('fecha', inicial: _fechaInicial);
    return [
      ..._destinatario(catalogo),
      _lista('insumo_id', 'Producto veterinario', {
        for (final p in catalogo.productos) p.id: p.nombre,
      }),
      _campoNumero(
        'dosis',
        producto == null
            ? 'Dosis por animal'
            : 'Dosis por animal (${producto.unidad})',
        0.01,
        1000,
      ),
      if (producto != null) ...[
        Text(
          'Stock del catálogo: ${producto.stock} ${producto.unidad}. Carencia: ${producto.carencia} días.',
        ),
        if (dosis != null && dosis.isFinite && dosis > 0 && cabezas > 0)
          Text(
            'Consumo estimado para $cabezas animal(es): ${(dosis * cabezas).toStringAsFixed(2)} ${producto.unidad}.',
          ),
        if (dosis != null && dosis.isFinite && dosis * cabezas > producto.stock)
          const Text(
            'El consumo supera el stock del catálogo. Se verificará el stock al sincronizar.',
          ),
        if (fecha != null && producto.carencia > 0)
          Text(
            'Fin estimado del retiro: ${fechaVisible(fechaIso(DateTime.parse('${fecha}T00:00:00Z').add(Duration(days: producto.carencia))))}.',
          ),
      ],
      _lista('tipo', 'Tipo de tratamiento', const {
        'CURATIVO': 'Curativo',
        'PREVENTIVO': 'Preventivo',
        'VACUNACION': 'Vacunación',
        'DESPARASITACION': 'Desparasitación',
        'VITAMINICO': 'Vitamínico',
      }),
      _lista('via', 'Vía de aplicación', const {
        'INTRAMUSCULAR': 'Intramuscular',
        'SUBCUTANEA': 'Subcutánea',
        'INTRAVENOSA': 'Intravenosa',
        'ORAL': 'Oral',
        'TOPICA': 'Tópica',
      }),
      _campo('diagnostico', 'Diagnóstico (opcional)'),
    ];
  }

  List<Widget> _alta(Catalogo catalogo) => [
    _campo(
      'caravana_visual',
      'DIIO',
      validar: (valor) {
        final diio = normalizarDiio(valor ?? '');
        if (diio.isEmpty && _valor('numero_interno').isEmpty) {
          return 'Ingresá el DIIO o el número interno.';
        }
        if (diio.runes.length > 40) {
          return 'El DIIO admite hasta 40 caracteres.';
        }
        if (diio.isNotEmpty &&
            cumpleFormatoDiio(diio, catalogo.formatoDiio) == false) {
          return 'El DIIO no coincide con el formato del campo.';
        }
        return null;
      },
    ),
    _campo(
      'numero_interno',
      'Número interno',
      validar: (valor) => (valor ?? '').trim().runes.length > 40
          ? 'El número interno admite hasta 40 caracteres.'
          : null,
    ),
    _campo(
      'eid',
      'EID (opcional)',
      teclado: TextInputType.number,
      validar: (valor) {
        final eid = _valor('eid').replaceAll(' ', '');
        return eid.isEmpty || RegExp(r'^\d{15}$').hasMatch(eid)
            ? null
            : 'El EID debe tener 15 dígitos.';
      },
    ),
    _lista('sexo', 'Sexo', const {
      'HEMBRA': 'Hembra',
      'MACHO': 'Macho',
      'MACHO_CASTRADO': 'Macho castrado',
    }),
    _lista('categoria', 'Categoría', const {
      'TERNERO': 'Ternero',
      'TERNERA': 'Ternera',
      'NOVILLO': 'Novillo',
      'VAQUILLA': 'Vaquilla',
      'VACA': 'Vaca',
      'TORO': 'Toro',
      'BUEY': 'Buey',
    }),
    _lista('etapa', 'Etapa', const {
      'CRIA': 'Cría',
      'RECRIA': 'Recría',
      'ENGORDA': 'Engorda',
      'REPRODUCCION': 'Reproducción',
    }),
    _lista('origen', 'Origen', const {
      'COMPRADO': 'Comprado',
      'NACIDO_EN_PREDIO': 'Nacido en predio',
    }),
    _campoNumero('peso_ingreso_kg', 'Peso de ingreso (kg)', 10, 1500),
    _campoFecha(
      'fecha_nacimiento',
      'Fecha de nacimiento (opcional)',
      opcional: true,
    ),
    _lista(
      'corral_id',
      'Corral (opcional)',
      _corrales(catalogo),
      opcional: true,
    ),
    _campo('raza', 'Raza (opcional)'),
  ];

  @override
  Widget build(BuildContext context) {
    final catalogo = ref.watch(catalogoProvider).value?.catalogo;
    final permitido =
        ref.watch(sesionProvider).value?.operaciones.contains(_tipo) ?? false;
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (salio, _) {
        if (!salio && !_guardando) widget.volver();
      },
      child: Scaffold(
        appBar: AppBar(
          leading: BackButton(onPressed: _guardando ? null : widget.volver),
          title: Text(widget.tarea.titulo),
        ),
        body: catalogo == null
            ? const Center(child: Text('Faltan los datos del campo.'))
            : Form(
                key: _form,
                child: SingleChildScrollView(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: 14,
                    children: [
                      _campoFecha(
                        'fecha',
                        _tipo == 'ANIMAL' ? 'Fecha de ingreso' : 'Fecha',
                      ),
                      ...switch (_tipo) {
                        'ENTREGA' => _entrega(catalogo),
                        'TRATAMIENTO' => _tratamiento(catalogo),
                        'ANIMAL' => _alta(catalogo),
                        'TRASLADO' => [
                          _lista(
                            'destino_id',
                            'Corral de destino',
                            _corrales(catalogo),
                          ),
                          ..._seleccionarAnimales(catalogo, multiple: true),
                          _campo('motivo', 'Motivo (opcional)'),
                        ],
                        'BAJA' => [
                          ..._seleccionarAnimales(catalogo),
                          _campo('causa', 'Causa presunta (opcional)'),
                        ],
                        _ => const <Widget>[],
                      },
                      if (!permitido)
                        const Text(
                          'Tu rol ya no permite registrar esta tarea.',
                        ),
                      if (_error case final error?)
                        Text(
                          error,
                          style: TextStyle(
                            color: Theme.of(context).colorScheme.error,
                          ),
                        ),
                      FilledButton(
                        key: const ValueKey('guardar-manejo'),
                        onPressed: _guardando || !permitido
                            ? null
                            : () => _guardar(catalogo),
                        child: Text(
                          _guardando ? 'Guardando…' : 'Guardar en el teléfono',
                        ),
                      ),
                    ],
                  ),
                ),
              ),
      ),
    );
  }

  Map<String, dynamic>? _datos(Catalogo catalogo) {
    final fecha = _fecha('fecha', inicial: _fechaInicial)!;
    final corral = _opcion<int>('corral_id');
    final animal = _animales.values.firstOrNull;
    final requiereAnimal =
        _tipo == 'BAJA' ||
        _tipo == 'TRASLADO' ||
        (!_corral && (_tipo == 'ENTREGA' || _tipo == 'TRATAMIENTO'));
    if (requiereAnimal && animal == null) {
      setState(() => _error = 'Seleccioná al menos un animal.');
      return null;
    }
    final datos = <String, dynamic>{
      if (_tipo == 'ANIMAL') 'fecha_ingreso': fecha else 'fecha': fecha,
      if (_tipo == 'ENTREGA' || _tipo == 'TRATAMIENTO')
        if (_corral) 'corral_id': corral else 'animal_id': animal!.id,
    };
    switch (_tipo) {
      case 'ENTREGA':
        datos.addAll({
          'racion_id': _opciones['racion_id'],
          'cantidad': _numero('cantidad'),
          'unidad': _opciones['unidad'],
          'base': _opciones['base'],
          'numero_entrega': _opciones['numero_entrega'],
          'kg_planificados': ?_numero('kg_planificados'),
        });
      case 'TRATAMIENTO':
        datos.addAll({
          'insumo_id': _opciones['insumo_id'],
          'dosis': _numero('dosis'),
          'tipo': _opciones['tipo'],
          'via': _opciones['via'],
          if (_valor('diagnostico').isNotEmpty)
            'diagnostico': _valor('diagnostico'),
        });
      case 'TRASLADO':
        final destino = _opcion<int>('destino_id');
        if (_animales.values.every((animal) => animal.corralId == destino)) {
          setState(
            () => _error = 'Los animales seleccionados ya están en ese corral.',
          );
          return null;
        }
        final identificaciones = <String>[];
        for (final animal in _animales.values) {
          final identificacion = identificacionTraslado(
            animal,
            catalogo.animales,
          );
          if (identificacion == null) {
            setState(
              () => _error =
                  '${animal.nombre} necesita una identificación única para el traslado.',
            );
            return null;
          }
          identificaciones.add(identificacion);
        }
        datos.addAll({
          'destino_id': destino,
          'identificaciones': identificaciones,
          if (_valor('motivo').isNotEmpty) 'motivo': _valor('motivo'),
        });
      case 'ANIMAL':
        datos.addAll({
          if (_valor('caravana_visual').isNotEmpty)
            'caravana_visual': normalizarDiio(_valor('caravana_visual')),
          if (_valor('numero_interno').isNotEmpty)
            'numero_interno': _valor('numero_interno'),
          if (_valor('eid').isNotEmpty)
            'eid': _valor('eid').replaceAll(' ', ''),
          for (final campo in ['sexo', 'categoria', 'etapa', 'origen'])
            campo: _opciones[campo],
          'corral_id': ?corral,
          'peso_ingreso_kg': _numero('peso_ingreso_kg'),
          'fecha_nacimiento': ?_fecha('fecha_nacimiento'),
          if (_valor('raza').isNotEmpty) 'raza': _valor('raza'),
        });
      case 'BAJA':
        datos.addAll({
          'animal_id': animal!.id,
          if (_valor('causa').isNotEmpty) 'causa': _valor('causa'),
        });
    }
    return datos;
  }

  Future<void> _guardar(Catalogo catalogo) async {
    if (_guardando) return;
    setState(() => _error = null);
    if (!_form.currentState!.validate()) {
      setState(() => _error = 'Revisá los campos marcados antes de guardar.');
      return;
    }
    final datos = _datos(catalogo);
    final sesion = ref.read(sesionProvider).value;
    if (datos == null ||
        sesion == null ||
        !sesion.operaciones.contains(_tipo)) {
      return;
    }
    setState(() => _guardando = true);
    try {
      if (_tipo == 'BAJA') {
        final nombre = _animales.values.single.nombre;
        final confirmar = await showDialog<bool>(
          context: context,
          builder: (contexto) => AlertDialog(
            title: const Text('Confirmar baja por muerte'),
            content: Text(
              'Al sincronizar, el animal $nombre saldrá del inventario activo.',
            ),
            actions: [
              TextButton(
                onPressed: () => Navigator.pop(contexto, false),
                child: const Text('Cancelar'),
              ),
              FilledButton(
                onPressed: () => Navigator.pop(contexto, true),
                child: const Text('Confirmar baja'),
              ),
            ],
          ),
        );
        if (confirmar != true || !mounted) return;
      }
      final actual = ref.read(sesionProvider).value;
      if (actual == null ||
          actual.token != sesion.token ||
          !actual.operaciones.contains(_tipo)) {
        return;
      }
      await ref.read(almacenEnviosProvider).agregar(sesion, _tipo, datos);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Registro guardado en el teléfono.')),
      );
      widget.volver();
    } catch (_) {
      if (mounted) {
        setState(
          () => _error = 'No se pudo guardar el registro. Intentá de nuevo.',
        );
      }
    } finally {
      if (mounted) setState(() => _guardando = false);
    }
  }
}
